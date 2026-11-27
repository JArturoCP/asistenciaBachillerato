import 'dotenv/config'

import crypto from 'node:crypto'
import { readdir, unlink } from 'node:fs/promises'
import path from 'node:path'
import process from 'node:process'

import makeWASocket, {
  DisconnectReason,
  fetchLatestWaWebVersion,
  makeCacheableSignalKeyStore,
  useMultiFileAuthState,
} from '@whiskeysockets/baileys'
import express from 'express'
import pino from 'pino'
import QRCode from 'qrcode'

const app = express()
app.use(express.json({ limit: '64kb' }))

const HOST = process.env.HOST || '127.0.0.1'
const PORT = Number(process.env.PORT || 3001)
const TOKEN = process.env.WHATSAPP_SERVICE_TOKEN || ''
const AUTH_DIR = path.resolve(process.cwd(), process.env.AUTH_DIR || './auth')
const LOG_LEVEL = process.env.LOG_LEVEL || 'info'

const logger = pino({ level: LOG_LEVEL })
const baileysLogger = pino({ level: process.env.BAILEYS_LOG_LEVEL || 'warn' })

let socket = null
let latestQr = null
let qrUpdatedAt = null
let connectionStatus = 'starting'
let connectedNumber = null
let connectedAt = null
let connecting = false
let reconnectTimer = null
let disconnecting = false
let lastDisconnectCode = null
let refreshVersion = false
let nextVersionCheck = 0
let waVersion
let resetAuthOnReconnect = false

async function clearAuthFiles() {
  const entries = await readdir(AUTH_DIR, { withFileTypes: true }).catch((error) => {
    if (error.code === 'ENOENT') return []
    throw error
  })

  // Baileys guarda credenciales y claves en archivos JSON dentro de AUTH_DIR.
  // Conservar el directorio evita depender de permisos de escritura en su padre.
  for (const entry of entries) {
    if (!entry.isFile() || !entry.name.endsWith('.json')) continue
    await unlink(path.join(AUTH_DIR, entry.name)).catch((error) => {
      if (error.code !== 'ENOENT') throw error
    })
  }
}

function tokenMatches(providedToken) {
  if (!TOKEN || !providedToken) return false

  const expected = Buffer.from(TOKEN)
  const provided = Buffer.from(providedToken)

  if (expected.length !== provided.length) return false

  return crypto.timingSafeEqual(expected, provided)
}

function authenticate(req, res, next) {
  const authorization = req.get('authorization') || ''
  const providedToken = authorization.startsWith('Bearer ')
    ? authorization.slice(7)
    : ''

  if (!TOKEN) {
    return res.status(500).json({
      ok: false,
      message: 'WHATSAPP_SERVICE_TOKEN no está configurado en el microservicio.',
    })
  }

  if (!tokenMatches(providedToken)) {
    return res.status(401).json({
      ok: false,
      message: 'No autorizado.',
    })
  }

  next()
}

function normalizePhone(phone) {
  let digits = String(phone || '').replace(/\D/g, '')

  if (digits.length === 10) {
    digits = `52${digits}`
  }

  // Compatibilidad con números mexicanos guardados con el antiguo prefijo +521.
  if (digits.length === 13 && digits.startsWith('521')) {
    digits = `52${digits.slice(3)}`
  }

  return digits
}

function displayNumber(userId) {
  if (!userId) return null

  const raw = String(userId).split('@')[0].split(':')[0]
  return raw || null
}

function disconnectStatusCode(error) {
  return error?.output?.statusCode
    ?? error?.data?.statusCode
    ?? error?.statusCode
    ?? null
}

function scheduleReconnect(delayMs = 3000) {
  if (reconnectTimer) clearTimeout(reconnectTimer)

  reconnectTimer = setTimeout(() => {
    reconnectTimer = null
    connectWhatsApp().catch((error) => {
      logger.error({ err: error }, 'No fue posible reconectar WhatsApp')
      scheduleReconnect(5000)
    })
  }, delayMs)
}

async function connectWhatsApp() {
  if (connecting || disconnecting || connectionStatus === 'connected') return

  connecting = true
  connectionStatus = 'connecting'

  try {
    if (resetAuthOnReconnect) {
      await clearAuthFiles()
      resetAuthOnReconnect = false
      logger.info('Credenciales de WhatsApp cerradas eliminadas; se solicitará un QR nuevo')
    }

    if (refreshVersion && Date.now() >= nextVersionCheck) {
      nextVersionCheck = Date.now() + 5 * 60_000
      const result = await fetchLatestWaWebVersion({ signal: AbortSignal.timeout(5000) })
      if (result.isLatest) {
        waVersion = result.version
        logger.info({ version: waVersion.join('.') }, 'Versión de WhatsApp Web actualizada tras rechazo de conexión')
      } else {
        logger.warn({ err: result.error }, 'No fue posible consultar la versión actual de WhatsApp Web')
      }
    }

    const { state, saveCreds } = await useMultiFileAuthState(AUTH_DIR)

    const newSocket = makeWASocket({
      ...(waVersion ? { version: waVersion } : {}),
      auth: {
        creds: state.creds,
        keys: makeCacheableSignalKeyStore(state.keys, baileysLogger),
      },
      logger: baileysLogger,
      syncFullHistory: false,
      markOnlineOnConnect: false,
      generateHighQualityLinkPreview: false,
    })

    socket = newSocket
    newSocket.ev.on('creds.update', () => {
      if (socket === newSocket) {
        saveCreds().catch((error) => logger.error({ err: error }, 'No fue posible guardar la sesión de WhatsApp'))
      }
    })

    newSocket.ev.on('connection.update', async (update) => {
      if (socket !== newSocket) return
      const { connection, lastDisconnect, qr } = update

      if (qr) {
        latestQr = qr
        qrUpdatedAt = new Date().toISOString()
        connectionStatus = 'waiting_qr'
        lastDisconnectCode = null
        refreshVersion = false
        connectedNumber = null
        connectedAt = null
        logger.info('Nuevo QR de WhatsApp disponible')
      }

      if (connection === 'open') {
        latestQr = null
        qrUpdatedAt = null
        connectionStatus = 'connected'
        lastDisconnectCode = null
        refreshVersion = false
        connectedNumber = displayNumber(newSocket.user?.id)
        connectedAt = new Date().toISOString()
        connecting = false
        logger.info({ number: connectedNumber }, 'WhatsApp conectado')
      }

      if (connection === 'close') {
        const statusCode = disconnectStatusCode(lastDisconnect?.error)
        const loggedOut = statusCode === DisconnectReason.loggedOut && Boolean(state.creds.me)
        const rejectedBeforeQr = !state.creds.me && !latestQr && statusCode === DisconnectReason.loggedOut
        if (statusCode === 405 || rejectedBeforeQr) refreshVersion = true
        lastDisconnectCode = statusCode

        socket = null
        latestQr = null
        qrUpdatedAt = null
        connectedNumber = null
        connectedAt = null
        connecting = false
        connectionStatus = loggedOut ? 'logged_out' : 'disconnected'

        logger.warn({ statusCode, loggedOut, rejectedBeforeQr }, 'Conexión de WhatsApp cerrada')

        if (loggedOut) {
          resetAuthOnReconnect = true
          scheduleReconnect(1200)
        } else {
          scheduleReconnect()
        }
      }
    })
  } catch (error) {
    connecting = false
    connectionStatus = 'error'
    throw error
  }
}

app.get('/health', (_req, res) => {
  res.json({
    ok: true,
    service: 'sigo-whatsapp-service',
    status: connectionStatus,
  })
})

app.get('/status', authenticate, (_req, res) => {
  res.json({
    ok: true,
    status: connectionStatus,
    connected: connectionStatus === 'connected',
    number: connectedNumber,
    connectedAt,
    hasQr: Boolean(latestQr),
    qrUpdatedAt,
    lastDisconnectCode,
  })
})

app.get('/qr', authenticate, async (_req, res) => {
  res.set('Cache-Control', 'no-store')
  if (connectionStatus === 'connected') {
    return res.json({
      ok: true,
      connected: true,
      qr: null,
    })
  }

  if (!latestQr) {
    return res.status(404).json({
      ok: false,
      connected: false,
      qr: null,
      message: 'El código QR todavía no está disponible.',
    })
  }

  try {
    const qr = latestQr
    const qrImage = await QRCode.toDataURL(qr, {
      width: 360,
      margin: 1,
    })

    if (qr !== latestQr) {
      return res.status(404).json({ ok: false, qr: null, message: 'El código QR se está renovando.' })
    }

    return res.json({
      ok: true,
      connected: false,
      qr: qrImage,
      qrUpdatedAt,
    })
  } catch (error) {
    logger.error({ err: error }, 'No fue posible generar la imagen del QR')

    return res.status(500).json({
      ok: false,
      message: 'No fue posible generar el código QR.',
    })
  }
})

app.post('/send', authenticate, async (req, res) => {
  const phone = normalizePhone(req.body?.phone)
  const message = typeof req.body?.message === 'string'
    ? req.body.message.trim()
    : ''

  if (!phone || !message) {
    return res.status(422).json({
      ok: false,
      message: 'phone y message son obligatorios.',
    })
  }

  if (!socket || connectionStatus !== 'connected') {
    return res.status(503).json({
      ok: false,
      message: 'WhatsApp no está conectado.',
    })
  }

  try {
    const matches = await socket.onWhatsApp(phone)
    const recipient = matches?.find((item) => item?.exists)?.jid

    if (!recipient) {
      return res.status(404).json({
        ok: false,
        message: 'El número indicado no está disponible en WhatsApp.',
      })
    }

    const sent = await socket.sendMessage(recipient, { text: message })

    return res.json({
      ok: true,
      recipient: phone,
      jid: recipient,
      messageId: sent?.key?.id || null,
    })
  } catch (error) {
    logger.error({ err: error, phone }, 'Error enviando mensaje de WhatsApp')

    return res.status(500).json({
      ok: false,
      message: 'No fue posible enviar el mensaje.',
    })
  }
})

app.post('/logout', authenticate, async (_req, res) => {
  if (disconnecting || (connecting && !socket)) {
    return res.status(409).json({ ok: false, message: 'Hay otra operación de conexión en curso.' })
  }

  disconnecting = true
  if (reconnectTimer) {
    clearTimeout(reconnectTimer)
    reconnectTimer = null
  }

  try {
    const previousSocket = socket
    socket = null
    if (previousSocket) {
      try {
        await previousSocket.logout()
      } catch (error) {
        logger.warn({ err: error }, 'La sesión ya estaba cerrada o no respondió al logout')
      }
    }

    latestQr = null
    qrUpdatedAt = null
    connectedNumber = null
    connectedAt = null
    connecting = false
    connectionStatus = 'starting'
    lastDisconnectCode = null

    resetAuthOnReconnect = true
    scheduleReconnect(1200)

    return res.json({
      ok: true,
      message: 'Sesión desvinculada. Se generará un nuevo QR.',
    })
  } catch (error) {
    connectionStatus = 'error'
    logger.error({ err: error }, 'No fue posible desvincular WhatsApp')

    return res.status(500).json({
      ok: false,
      message: 'No fue posible desvincular WhatsApp.',
    })
  } finally {
    disconnecting = false
  }
})

app.use((_req, res) => {
  res.status(404).json({ ok: false, message: 'Ruta no encontrada.' })
})

const server = app.listen(PORT, HOST, () => {
  logger.info({ host: HOST, port: PORT }, 'SIGO WhatsApp Service iniciado')
})

connectWhatsApp().catch((error) => {
  logger.error({ err: error }, 'Error iniciando la conexión de WhatsApp')
  scheduleReconnect(5000)
})

function shutdown(signal) {
  logger.info({ signal }, 'Cerrando SIGO WhatsApp Service')

  if (reconnectTimer) clearTimeout(reconnectTimer)

  server.close(() => process.exit(0))

  setTimeout(() => process.exit(1), 5000).unref()
}

process.on('SIGINT', () => shutdown('SIGINT'))
process.on('SIGTERM', () => shutdown('SIGTERM'))
process.on('unhandledRejection', (error) => {
  logger.error({ err: error }, 'Unhandled promise rejection')
})
