# Administración web y control financiero (entrega 4)

Aplica a una instalación por campaña (un VPS, una base de datos). No hay multi-campaña nueva: la pantalla de campaña edita la campaña activa de la instalación.

## 1. Usuarios (`/ajustes/usuarios`)

Permiso `usuarios.manage` (super_admin y admin_campana). Menú: Administración > Usuarios.

- Lista con búsqueda (nombre, correo, documento), filtros por rol y estado, alta, edición (nombre, correo, teléfono, documento, rol, campañas), activar/desactivar y acciones de seguridad.
- Desactivar es baja lógica (`is_active = 0`): nunca se borra. Revoca sus tokens de API y cierra sus sesiones web.
- Restablecer contraseña: genera una clave temporal de 16 caracteres (mayúscula, minúscula, dígito y símbolo) que se muestra UNA sola vez, con `Cache-Control: no-store`. Queda marcada `debe_cambiar_password`: al ingresar, el panel solo deja abrir `/perfil` hasta que la persona la cambie (la API responde 403 `password_change_required` salvo para cambiar la clave). La nueva clave no puede ser igual a la temporal y sigue la política de contraseñas vigente.
- Cerrar sesiones: sube `sesion_version` del usuario (invalida todas sus sesiones web) y revoca sus tokens de API.
- Ni la contraseña temporal ni ningún hash se guardan en la auditoría ni en los logs.
- Todo queda auditado: `usuario.creado`, `usuario.editado`, `usuario.activado`, `usuario.desactivado`, `usuario.clave_restablecida`, `usuario.sesiones_cerradas`.

### Anti-escalamiento

- Un admin_campana no crea ni edita super_admin ni testigos (los testigos tienen su propia gestión).
- Solo asigna roles cuyos permisos queden cubiertos por los suyos (`Role::cubre`, que entiende comodines `modulo.*` y `*`).
- Solo ve y toca usuarios cuyas campañas activas estén todas dentro de las suyas; no asigna campañas que no tiene.
- No cambia su propio rol ni sus campañas (el envío se ignora).
- Nadie se desactiva a sí mismo; la instalación conserva siempre al menos un super_admin activo (no se puede desactivar ni bajarle el rol al último).
- Correo y documento únicos, también frente a usuarios dados de baja.
- "Roles y permisos" (`/ajustes/roles`) es solo lectura: matriz de roles contra permisos. No hay editor.

## 2. Campaña (`/ajustes/campana`)

Permiso `campana.edit`. Edita nombre, candidato, partido, coalición, lema, cargo, tipo de elección, departamento/municipio (el municipio debe pertenecer al departamento), fechas (fin no anterior al inicio), estado y contacto (`configuracion.contacto`, sin pisar el resto de la configuración). La plataforma rechaza marcar la campaña como segunda vuelta salvo para la Alcaldía Mayor de Bogotá (cargo de alcaldía y municipio 11001) o la Presidencia. Auditoría `campana.editada` sin exponer el documento del candidato. No hay carga de logo: no existe aún un servicio de subida de imágenes seguro.

## 3. Topes y alertas (`/finanzas/topes`)

Permiso `finanzas.topes`. La plataforma NO trae valores ni cita resoluciones: la campaña digita tope de gastos, límite de donación por donante y límite por donación en efectivo (columnas de `topes_legales`), con la fuente normativa (texto libre, obligatoria si hay algún valor) y su fecha. Vacío o 0 significa "no configurado" y las pantallas muestran "Tope no configurado" o "Límite no configurado".

Consumo (`ControlTopesService`, cálculo único para web y API; solo COP):

- Ejecutado = gastos aprobados + pagados + reportados. Comprometido = pendientes. Rechazados no cuentan. Gastos en otra moneda no se suman (se avisa cuántos son).
- Porcentaje, saldo y proyección lineal simple al ritmo diario hasta la fecha de elección (es una extrapolación, no una predicción).
- Donaciones: acumulado de donaciones confirmadas por donante contra el límite individual, y cada donación en efectivo contra el límite en efectivo.
- Niveles: aviso 80 %, crítico 90 %, tope 100 % (alcanzado), excedido (> 100 %, se compara el valor exacto, no el porcentaje redondeado). Umbrales en `config/finanzas.php`.

Al superar el tope (registrar o aprobar un gasto; registrar una donación sobre un límite): por defecto no se bloquea, pero se exige marcar la confirmación e indicar un motivo de al menos 10 caracteres, que queda auditado (`finanzas.gasto_excede_tope`, `finanzas.gasto_aprobado_sobre_tope`, `finanzas.donacion_excede_limite`). Con `FINANZAS_BLOQUEO_DURO=true` (o `finanzas.bloqueo_duro`) se rechaza siempre y el intento queda auditado.

La API conserva su contrato (registra y marca `requiere_validacion`), añade avisos de nivel y acepta `confirmar_exceso`/`motivo_exceso`.

## 4. Libro de ingresos y gastos para el CNE (`/finanzas/reporte-cne`)

Permiso `finanzas.reporte_cne`. Es un respaldo ordenado de lo registrado, **NO el formato oficial de Cuentas Claras**: el contador debe transcribirlo al formulario vigente.

- Periodo a elección; vista previa con totales, subtotales (ingresos por forma de pago, gastos por categoría), comparación con el tope y lo que queda fuera (pendientes, rechazados, otra moneda).
- Entran: donaciones confirmadas y gastos aprobados/pagados del periodo, en COP.
- "Pendientes de completar": donaciones sin identificación o soporte y gastos sin proveedor, NIT, factura o forma de pago.
- Exporta Excel, CSV y PDF. Cada generación se guarda en `storage/reportes_cne/{campana}/` y se registra en `reportes_cne` con SHA-256, periodo, usuario y los ids incluidos. La descarga verifica el hash y no entrega un archivo alterado.
- `config/reporte_cne.php` (correspondencia de categorías y formas de pago con códigos del CNE) viene VACÍO a propósito; lo diligencia el contador o gerente con el formulario oficial. La columna "Código/concepto CNE (por diligenciar)" es opcional.
- Generar NO marca nada como reportado. "Marcar como reportados los N registros de este reporte" es una acción separada, auditada, que solo marca lo que el libro incluyó y aún no estaba reportado (`numero_reporte_cne = LIBRO-{id}`). Solo un super_admin puede revertirla, con motivo (`finanzas.libro_marcado_reportado`, `finanzas.libro_desmarcado_reportado`).

## 5. Salir de la PWA de testigos

`POST /api/auth/logout` (el que usa el botón "Salir" de `/testigos/perfil`) revoca el token y, si la sesión web activa es del mismo usuario, también la cierra. No hay cambios en `testigos.js`. Limitación: si el token ya venció, la sesión web no se cierra por esa vía.

## 6. Migración `2026_12_08_160_administracion_finanzas.sql`

No destructiva e idempotente (patrón `information_schema`). Añade columnas a `users` (`debe_cambiar_password`, `sesion_version`, `password_changed_at`), `topes_legales` (`fuente_normativa`, `fecha_fuente`, `actualizado_por_id`), `reportes_cne` (formato, hash, bytes, ruta, resumen, ids incluidos, marcado/desmarcado) y `reporte_cne_id` en `gastos` y `donaciones`; crea los permisos `usuarios.manage`, `finanzas.topes`, `finanzas.reporte_cne` y los agrega a admin_campana.

Reversión manual (solo si fuera necesario; borra datos de las columnas nuevas): ver la cabecera del archivo SQL, que lista los `ALTER TABLE ... DROP FOREIGN KEY/COLUMN` en orden inverso y el retiro de los permisos. Los roles quedan como estaban si se quitan además los tres permisos de `roles.permissions`.

## 7. Pendientes de revisión contable y jurídica

- Que el contador valide qué ingresos/gastos y qué campos exige el formulario vigente del CNE y diligencie `config/reporte_cne.php`.
- Que el asesor jurídico confirme los valores de los topes y la fuente normativa que se digite, y la política por defecto (confirmación con motivo vs. bloqueo duro).
- Solo se manejan valores en COP; el límite en efectivo se compara por donación individual.
- Las sesiones web no se pueden listar (solo cerrar todas); no hay carga de logo; no hay segundo factor de autenticación en el sistema.
