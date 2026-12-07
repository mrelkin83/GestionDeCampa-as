<?php
/**
 * Campo de formulario con su etiqueta, su error y su valor recordado.
 *
 * Si la validacion falla, el controlador guarda lo escrito y los errores
 * en la sesion; aqui se repueblan, que es lo que hacia el estado del
 * formulario en React.
 *
 * @var App\Core\View $this
 * @var string $nombre
 * @var string $etiqueta
 * @var string $tipo
 * @var array<string, mixed> $old
 * @var array<string, list<string>> $errores
 * @var mixed $valor
 * @var list<array{valor: string, texto: string}>|null $opciones
 */

$tipo = $tipo ?? 'text';
$errorCampo = $errores[$nombre] ?? [];
$actual = $old[$nombre] ?? ($valor ?? '');
$clases = 'mt-1 block w-full rounded-lg border px-3 py-2 text-sm shadow-sm focus:border-primary-500 focus:ring-primary-500 '
    . ($errorCampo === [] ? 'border-gray-300' : 'border-red-400');
?>
<div class="<?= $this->e($ancho ?? '') ?>">
    <label for="<?= $this->e($nombre) ?>" class="block text-sm font-medium text-gray-700">
        <?= $this->e($etiqueta) ?>
        <?php if (!empty($requerido)): ?><span class="text-red-500">*</span><?php endif; ?>
    </label>

    <?php if ($tipo === 'textarea'): ?>
        <textarea id="<?= $this->e($nombre) ?>" name="<?= $this->e($nombre) ?>" rows="<?= (int) ($filas ?? 3) ?>"
                  class="<?= $clases ?>"><?= $this->e($actual) ?></textarea>
    <?php elseif ($tipo === 'select'): ?>
        <select id="<?= $this->e($nombre) ?>" name="<?= $this->e($nombre) ?>" class="<?= $clases ?><?= !empty($deshabilitado) ? ' bg-gray-100 text-gray-500' : '' ?>"
                <?= !empty($deshabilitado) ? 'disabled' : '' ?>>
            <?php if (!empty($vacio)): ?>
                <option value=""><?= $this->e($vacio) ?></option>
            <?php endif; ?>
            <?php foreach (($opciones ?? []) as $opcion): ?>
                <option value="<?= $this->e($opcion['valor']) ?>"
                    <?= (string) $actual === (string) $opcion['valor'] ? 'selected' : '' ?>>
                    <?= $this->e($opcion['texto']) ?>
                </option>
            <?php endforeach; ?>
        </select>
    <?php elseif ($tipo === 'checkbox'): ?>
        <label class="mt-2 flex items-center gap-2 text-sm text-gray-700">
            <input type="checkbox" name="<?= $this->e($nombre) ?>" value="1"
                   class="h-4 w-4 rounded border-gray-300 text-primary-600"
                   <?= (string) $actual === '1' || $actual === true ? 'checked' : '' ?>>
            <?= $this->e($ayuda ?? 'Si') ?>
        </label>
    <?php else: ?>
        <input type="<?= $this->e($tipo) ?>" id="<?= $this->e($nombre) ?>" name="<?= $this->e($nombre) ?>"
               value="<?= $this->e($actual) ?>" class="<?= $clases ?>"
               <?= isset($paso) ? 'step="' . $this->e($paso) . '"' : '' ?>
               <?= !empty($requerido) ? 'required' : '' ?>>
    <?php endif; ?>

    <?php foreach ($errorCampo as $error): ?>
        <p class="mt-1 text-xs text-red-600"><?= $this->e($error) ?></p>
    <?php endforeach; ?>

    <?php if (!empty($ayuda) && ($tipo ?? '') !== 'checkbox'): ?>
        <p class="mt-1 text-xs text-gray-500"><?= $this->e($ayuda) ?></p>
    <?php endif; ?>
</div>
