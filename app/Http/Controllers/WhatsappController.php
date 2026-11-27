<?php

namespace App\Http\Controllers;

use App\Services\WhatsAppService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class WhatsappController extends Controller
{
    public function index(WhatsAppService $whatsAppService): Response
    {
        return response()->view('whatsapp', $this->connectionState($whatsAppService))
            ->header('Cache-Control', 'no-store, private');
    }

    public function status(WhatsAppService $whatsAppService): JsonResponse
    {
        return response()->json($this->connectionState($whatsAppService))
            ->header('Cache-Control', 'no-store, private');
    }

    private function connectionState(WhatsAppService $whatsAppService): array
    {
        $status = $whatsAppService->status();
        $qrResponse = ($status['ok'] ?? false) && ! ($status['connected'] ?? false)
            ? $whatsAppService->qr()
            : [];

        return [
            'status' => $status,
            'qr' => $qrResponse['qr'] ?? null,
            'qrMessage' => $qrResponse['message'] ?? $status['message'] ?? null,
        ];
    }

    public function store(Request $request, WhatsAppService $whatsAppService): RedirectResponse
    {
        $validated = $request->validate([
            'phone' => ['required', 'string', 'max:25'],
            'message' => ['required', 'string', 'max:4096'],
        ]);

        $sent = $whatsAppService->sendMessage(
            $validated['phone'],
            $validated['message']
        );

        if ($sent) {
            return back()->with('success', 'Mensaje de prueba enviado correctamente por WhatsApp.');
        }

        return back()
            ->withInput()
            ->with('error', 'No fue posible enviar el mensaje. Verifique que Baileys esté activo y WhatsApp aparezca como conectado.');
    }

    public function logout(WhatsAppService $whatsAppService): RedirectResponse
    {
        if ($whatsAppService->logout()) {
            return back()->with('success', 'WhatsApp fue desvinculado. En unos segundos aparecerá un nuevo código QR.');
        }

        return back()->with('error', 'No fue posible desvincular WhatsApp. Revise el estado del microservicio.');
    }
}
