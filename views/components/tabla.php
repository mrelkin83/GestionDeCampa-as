<?php
/**
 * Tabla de datos.
 *
 * Recibe las columnas y las filas ya preparadas por la pagina, de modo
 * que todas las tablas de la aplicacion comparten el mismo marcado y el
 * mismo comportamiento responsive. Equivale al componente Table de la
 * interfaz anterior.
 *
 * Cada columna es ['titulo' => ..., 'clase' => ...] y cada celda de una
 * fila puede ser texto -que se escapa- o ['html' => ...] cuando la pagina
 * ya compuso marcado seguro, como una etiqueta de estado o un enlace.
 *
 * @var App\Core\View $this
 * @var list<array{titulo: string, clase?: string}> $columnas
 * @var list<list<mixed>> $filas
 */
?>
<div class="overflow-x-auto rounded-lg border border-gray-200 bg-white">
    <table class="min-w-full divide-y divide-gray-200 text-sm">
        <thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-500">
            <tr>
                <?php foreach ($columnas as $columna): ?>
                    <th scope="col" class="px-5 py-3 <?= $this->e($columna['clase'] ?? 'text-left') ?>">
                        <?= $this->e($columna['titulo']) ?>
                    </th>
                <?php endforeach; ?>
            </tr>
        </thead>
        <tbody class="divide-y divide-gray-100">
            <?php foreach ($filas as $fila): ?>
                <tr class="hover:bg-gray-50">
                    <?php foreach ($fila as $i => $celda): ?>
                        <td class="px-5 py-3 align-middle <?= $this->e($columnas[$i]['clase'] ?? 'text-left') ?>">
                            <?php if (is_array($celda) && isset($celda['html'])): ?>
                                <?= $celda['html'] ?>
                            <?php else: ?>
                                <?= $this->e($celda) ?>
                            <?php endif; ?>
                        </td>
                    <?php endforeach; ?>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
