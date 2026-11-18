<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Ingresar · Sistema de Sucursales</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="grid min-h-screen place-items-center bg-stone-100 px-4 py-10 text-stone-900">
    <main class="w-full max-w-md rounded-3xl border border-stone-200 bg-white p-8 shadow-xl shadow-stone-900/5 sm:p-10">
        <div class="mb-8 flex items-center gap-3">
            <span class="grid size-12 place-items-center rounded-2xl bg-amber-500 text-xl font-bold">D</span>
            <div><p class="font-semibold">Sistema de Sucursales</p><p class="text-sm text-stone-500">Acceso interno</p></div>
        </div>
        <h1 class="text-2xl font-semibold tracking-tight">Inicia sesión</h1>
        <p class="mt-2 text-sm text-stone-600">Ingresa con la cuenta que te asignó administración.</p>
        @if($errors->any())<p class="mt-4 rounded-lg bg-rose-50 p-3 text-sm text-rose-800">{{ $errors->first() }}</p>@endif
        <form class="mt-7 space-y-5" method="post" action="{{ route('login.store') }}">
            @csrf
            <label class="field-label">Correo electrónico<input class="field-input" type="email" name="email" value="{{ old('email') }}" required autocomplete="username" autofocus></label>
            <label class="field-label">Contraseña<input class="field-input" type="password" name="password" required autocomplete="current-password"></label>
            <label class="flex items-center gap-2 text-sm text-stone-600"><input class="size-4 rounded border-stone-300 accent-amber-500" type="checkbox" name="remember" value="1"> Mantener sesión iniciada</label>
            <button class="button-primary w-full" type="submit">Ingresar</button>
        </form>
        <p class="mt-8 border-t border-stone-100 pt-5 text-xs leading-5 text-stone-500">Entorno de demostración local. Las cuentas de prueba están documentadas en el README.</p>
    </main>
</body>
</html>
