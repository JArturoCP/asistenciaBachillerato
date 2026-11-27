@extends('layouts.guest')

@section('blockingDialog')
    <div class="modal-backdrop show" aria-hidden="true"></div>
    <div class="modal show d-block" role="dialog" aria-modal="true" aria-labelledby="initialPasswordTitle"
        aria-describedby="initialPasswordDescription">
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
            <form class="modal-content" method="POST" action="{{ route('password.initial.update') }}">
                @csrf
                @method('PUT')

                <div class="modal-header">
                    <h1 id="initialPasswordTitle" class="modal-title fs-5 fw-bold">
                        <i class="bi bi-shield-lock me-2" aria-hidden="true"></i>Cambio de contraseña obligatorio
                    </h1>
                </div>
                <div class="modal-body">
                    <p id="initialPasswordDescription">Para entrar al portal, reemplaza la contraseña predeterminada por una de al menos 8 caracteres.</p>
                    <div class="mb-3">
                        <label class="form-label" for="initial-password">Nueva contraseña</label>
                        <input id="initial-password" class="form-control @error('password') is-invalid @enderror"
                            name="password" type="password" autocomplete="new-password" minlength="8" maxlength="72"
                            aria-describedby="initialPasswordDescription @error('password') initialPasswordError @enderror" required autofocus>
                        @error('password')
                            <div id="initialPasswordError" class="invalid-feedback" role="alert">{{ $message }}</div>
                        @enderror
                    </div>
                    <div>
                        <label class="form-label" for="initial-password-confirmation">Confirma la nueva contraseña</label>
                        <input id="initial-password-confirmation" class="form-control" name="password_confirmation" type="password"
                            autocomplete="new-password" minlength="8" maxlength="72" required>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="submit" class="btn btn-wine">Guardar y continuar</button>
                </div>
            </form>
        </div>
    </div>
@endsection
