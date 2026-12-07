<?php
/**
 * Entrada de la PWA. Se incrusta en el layout y solo se muestra cuando no
 * hay token guardado en el dispositivo.
 *
 * @var App\Core\View $this
 */
?>
<form data-form-entrada class="rounded-xl border border-gray-200 bg-white p-5">
    <h2 class="mb-1 text-lg font-semibold">Entrar</h2>
    <p class="mb-5 text-sm text-gray-500">
        La primera vez hace falta conexion. Despues la aplicacion abre sin red.
    </p>

    <label class="block text-sm font-medium text-gray-700" for="email">Cedula o correo</label>
    <input id="email" name="email" type="text" inputmode="text" autocomplete="username" autocapitalize="none" required
           class="mb-4 mt-1 block w-full rounded-lg border border-gray-300 px-3 py-3 text-base">

    <label class="block text-sm font-medium text-gray-700" for="password">Contrasena</label>
    <input id="password" name="password" type="password" autocomplete="current-password" required
           class="mb-5 mt-1 block w-full rounded-lg border border-gray-300 px-3 py-3 text-base">

    <button type="submit" class="w-full rounded-lg bg-primary-600 px-4 py-3 text-base font-medium text-white">
        Entrar
    </button>
</form>
