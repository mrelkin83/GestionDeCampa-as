# Manual operativo del Día D

**Para:** testigos electorales, coordinadores y administradores de la instalación
**Versión:** 1.0, 2026-12-07. Describe el comportamiento del sistema después de la Fase D y su ronda de correcciones. Las notas marcadas **[Cambia con la Fase G]** indican comportamientos que se van a mejorar.
**Diseño de referencia:** [`DISENO-MAESTRO.md`](DISENO-MAESTRO.md)

> El preconteo es **informativo y preliminar**. No es un escrutinio ni un resultado oficial. Una alerta es un indicio que hay que revisar, no una prueba de fraude.

---

## Parte 1: Testigo electoral

### 1.1 Antes del Día D (mínimo 3 días antes)

1. **Recibe tu usuario y contraseña** del coordinador. Tu rol debe ser `testigo`.
2. **Instala la aplicación en tu celular:**
   - Abre en el navegador (Chrome en Android, Safari en iPhone) la dirección `https://<dominio-de-tu-campaña>/testigos/`.
   - Inicia sesión.
   - Android: menú ⋮ y luego **"Agregar a pantalla de inicio"** o **"Instalar app"**. iPhone: botón Compartir y luego **"Agregar a inicio"**.
   - Desde ese momento abre siempre la app desde el ícono, no desde el navegador.
3. **Verifica "Mis mesas".** Debes ver la(s) mesa(s) que te asignaron, con puesto y municipio.
   - Si aparece *"No tienes mesas asignadas todavía"*, avisa al coordinador **ya**. Sin asignación el sistema **rechaza tus actas**.
   - Si te cambian de mesa, abre la app **con conexión**: la lista se pide al servidor cada vez que abres "Mis mesas" y las asignaciones nuevas aparecen al recargar. Sin señal la app muestra la última lista guardada con el aviso *"Datos sin conexión, actualizados a las HH:MM"*; si ves ese aviso, la lista puede estar desactualizada.
4. **Haz una prueba** con el coordinador, si él habilita un entorno de práctica. No envíes actas de prueba en la instalación real.
5. **Prepara el celular:** batería cargada, batería externa, datos móviles activos y espacio libre para fotos.

### 1.2 Al cierre de la mesa: reportar el E-14

Abre la app y entra en **"Capturar acta"** (`/testigos/acta`).

1. **Elige el cargo** (por ejemplo Alcaldía o Concejo).
2. **Elige la mesa.** Solo aparecen las tuyas.
3. **Digita los votos de cada candidato** exactamente como aparecen en el E-14.
4. **Digita los totales:**
   - **Total de sufragantes** (obligatorio).
   - **Votos nulos** (obligatorio; si no hay, deja 0).
   - **Tarjetones no marcados** (obligatorio; si no hay, deja 0).
5. **Votos en blanco:** hay una casilla propia **"Votos en blanco"** junto a nulos y no marcados. Digita ahí el número del E-14 (si no hay, deja 0). Ya no lo escribas en Observaciones.
6. **Revisa la suma antes de enviar:** *votos de candidatos + voto en blanco + nulos + no marcados* debe ser igual a *total de sufragantes*. Si no da, la app te avisa en pantalla con la **diferencia** y, al pulsar enviar, te pide confirmar. Primero revisa lo que digitaste. Si el E-14 físico de verdad no cuadra, envía de todos modos: el acta queda marcada para revisión y el coordinador la valida con tu foto.
7. **Toma las fotos del E-14** (hasta **5** por acta, con **"Tomar foto"** o **"Elegir de la galería"**):
   - El acta completa, de frente, sin cortar bordes, con buena luz, sin sombra ni reflejo y enfocada.
   - Que se lean el encabezado (departamento, municipio, zona, puesto, mesa) y todas las casillas.
   - Formato JPG o PNG (la cámara del celular ya lo hace así).
   - La app reduce cada foto antes de guardarla (lado largo de 2000 px). Ves una miniatura de cada una y puedes quitarla con **"Quitar"**. Si una foto pesa más de 10 MB aun reducida, la app la rechaza y te lo dice.
   - La foto no es obligatoria, pero **sin foto el acta no se puede verificar**. Tómala siempre.
8. **Observaciones:** tachones, enmendaduras, reclamaciones, acta incompleta o cualquier novedad.
9. Pulsa **Enviar**. La app puede pedir tu ubicación; acéptala si puedes. Si la niegas, el acta se envía igual.

Después del envío, la revisión (alertas, comparación con la IA y validación) la hace el coordinador. **El testigo no ve esas alertas**; si hay un problema, el coordinador te llamará.

### 1.3 Sin señal o con señal intermitente

- La app **guarda el acta en el celular antes de enviarla**. Si no hay señal verás *"Acta guardada en el dispositivo..."*. **No la pierdes.**
- Entra en **"Pendientes"** (`/testigos/pendientes`). Ahí ves cada acta sin enviar con su mesa, la fecha, los intentos y el último error.
- El reenvío ocurre:
  - Al abrir la app.
  - Cuando el celular recupera conexión.
  - Al pulsar **"Enviar ahora"**.
- **Envío con la app cerrada:** en **Android con Chrome** el celular envía las actas pendientes **solo, aunque cierres la app**, en cuanto recupera señal. En **iPhone (Safari) eso no existe**: la app reintenta sola (a los 30 s, 1, 2, 5 y 10 min) **mientras esté abierta**, y de nuevo al volver a abrirla o al recuperar la conexión. Si usas iPhone y tienes pendientes, **deja la app abierta** o pulsa "Enviar ahora" hasta que Pendientes quede vacío.
- **Un acta nunca se envía dos veces:** si el envío se repite, el servidor lo reconoce y no la duplica.
- **Acta rechazada:** si el servidor la rechaza de forma definitiva (por ejemplo, mesa no asignada), aparece en Pendientes con el motivo. Puedes **Reintentar ahora** (si el coordinador ya corrigió la asignación) o **Descartar**.
- **Fotos no aceptadas:** si el servidor no acepta alguna foto, Pendientes muestra un aviso amarillo con el botón **Reenviar foto**: vuelve a capturar el acta con las fotos.
- **No desinstales la app ni borres los datos del navegador** mientras tengas pendientes: se perderían.

### 1.4 Mensajes que puedes ver

| Mensaje | Qué significa | Qué hacer |
|---|---|---|
| *"La mesa no está asignada a este testigo"* | Esa mesa no es tuya en el sistema | Llama al coordinador para que corrija la asignación. El acta queda en Pendientes y se reenvía después |
| *"Datos de validación incorrectos"* | Falta un campo obligatorio o un valor no es válido | Revisa los totales y los campos vacíos |
| *"Sin conexión"* | No hay red | Normal: el acta quedó guardada. Reintenta con señal |
| *"No se pudieron cargar las mesas. Revisa la conexión."* | Sin red al abrir Mis mesas | Busca señal y vuelve a abrir |
| *"No tienes mesas asignadas todavía."* | No hay asignación | Avisa al coordinador |

### 1.4b Novedades: incidencias y reclamaciones

Abre **Novedades** en el menú de abajo. Hay dos formularios (los dos botones de arriba). Todo se guarda primero en el teléfono y sale solo cuando hay señal, igual que las actas.

**Reportar una incidencia** (algo que pasa en la mesa o en el puesto y que tu coordinador debe saber):
1. Elige la mesa o «Todo el puesto», y el tipo: mesa no instalada, faltan jurados, apertura tardía, compra de votos, constreñimiento al votante, suplantación, intimidación a testigos, orden público, etc.
2. Describe lo que ves (mínimo 10 caracteres) y agrega fotos. La app guarda tu ubicación si el teléfono lo permite.
3. Las más graves (compra de votos, constreñimiento, suplantación, intimidación, orden público) entran como **críticas**: llama además a tu coordinador.

**Registrar una reclamación** (cuando el acta o el conteo no están bien):
1. **La reclamación se presenta POR ESCRITO a los jurados de votación, antes de firmar el acta.** La app no la presenta por ti: solo la registra para que los abogados le hagan seguimiento.
2. Pide que te reciban el escrito y **fotografía tu copia recibida o firmada**. Esa foto es la prueba clave.
3. En la app elige la mesa, el cargo, la causal, cuenta los hechos, lo que pediste (por ejemplo, recuento de votos) y qué respondieron los jurados.

Causales:

| Causal | Cuándo usarla |
|---|---|
| Votantes de más | Votaron más personas que las inscritas en la mesa |
| Las sumas no cuadran | Votos, nulos y no marcados no suman el total de sufragantes |
| Recuento negado | Pediste recontar y los jurados no aceptaron |
| Faltan firmas | El acta no tiene las firmas de los jurados |
| Datos erróneos en el acta | Mesa, zona, cargo u otros datos mal diligenciados |
| Votos mal asignados | Hay votos contados a quien no corresponde |
| Tachaduras o enmendaduras | El acta tiene tachones sin salvar |
| Otra causal | Cualquier otro hecho: descríbelo bien |

Si al enviar un acta la app te avisa de una **alerta crítica** (por ejemplo, la suma no cuadra), aparece el botón **Registrar reclamación por esta mesa**, con la mesa y la causal ya puestas. En «Mis novedades» ves el estado de cada una; lo que aún no salió aparece como «Pendiente de enviar».

### 1.5 Reglas de oro del testigo

1. **Envía cada acta una sola vez.** Si ya salió de Pendientes, ya llegó. **No la vuelvas a enviar** salvo que el coordinador te lo pida. Un reenvío crea una versión nueva que el coordinador debe revisar otra vez.
2. Digita **lo que dice el papel**, aunque te parezca un error. Las novedades van en Observaciones.
3. Foto siempre, completa y legible.
4. No cierres sesión ni borres datos con actas pendientes.
5. Ante cualquier duda, llama a tu coordinador **antes** de enviar.

---

## Parte 2: Coordinador

Rol requerido: `coordinador`, que trae el permiso `diad.actas.validate`. También pueden actuar `admin_campana` y `super_admin`.

### 2.1 Antes del Día D

- [ ] **Todos los testigos tienen usuario y mesa asignada.** Un testigo sin asignación no puede reportar. **[La asignación masiva llega con la Fase C]**
- [ ] Cada testigo instaló la app, entró y **vio sus mesas**.
- [ ] Tienes la lista de teléfonos de tus testigos y la de mesas sin cobertura.
- [ ] Probaste el acceso al tablero `/dia-d` desde tu computador, con tu usuario de coordinador.

### 2.2 Tablero del Día D: `/dia-d`

Muestra, por cargo y ámbito (mesa, puesto, municipio, departamento):
- Mesas reportadas sobre el total.
- Votos contados.
- Alertas sin resolver: se ven las 10 más graves.
- Resultados por candidato.

Se actualiza solo, en tiempo real. **Solo las actas VALIDADAS entran en los resultados del tablero.**

### 2.3 Revisar y validar un acta: `/dia-d/acta/{id}`

Se entra con el enlace **"Revisar acta"** del tablero. **[Cambia con la Fase G]** Todavía no hay un listado web de actas pendientes; usa las alertas del tablero como lista de trabajo.

En la pantalla de revisión:
1. **Mira la foto** con zoom.
2. **Compara** las cifras digitadas por el testigo con la foto. Si la IA está activa, verás también su lectura con la etiqueta **"Coincide"** o **"No coincide"** y las diferencias resaltadas en rojo.
3. Decide:
   - **"Validar acta":** las cifras corresponden a la foto. El acta entra en los resultados.
   - **"Marcar como observada":** hay un problema. Escribe un comentario claro: qué está mal y qué se hizo, por ejemplo "llamé al testigo, corrige foto". Si el acta ya estaba validada, sus votos salen de los resultados.
4. Si la foto está ilegible, llama al testigo y pídele otra foto. **No adivines cifras.**

**Versiones nuevas de una mesa ya validada:** si llega otra versión del acta (un reenvío o una corrección), la mesa **no pierde su validación de forma automática**. La versión nueva queda pendiente hasta que la valides explícitamente.

### 2.3b Atender incidencias críticas: `/dia-d/incidencias`

Rol requerido: `diad.incidencias.manage` (coordinador y administrador). El analista las ve pero no las cambia.

1. En el tablero `/dia-d` la tarjeta **Incidencias y reclamaciones** muestra las incidencias abiertas por gravedad y cuántas críticas siguen **sin atender**. Entra por «Ver incidencias».
2. La lista pone primero las críticas abiertas. Filtra por estado, gravedad, tipo o municipio. Abre una para ver la descripción, las fotos, la ubicación y el historial.
3. **Atiéndela:** pásala a «En revisión», asígnala a quien la resuelve y, si no es tan grave como parece (o es más grave), cambia la gravedad.
4. Para **resolver o descartar** escribe una nota de al menos 10 caracteres (qué se hizo y con quién se habló). Queda guardada con tu nombre y la hora.
5. Si es de orden público o intimidación, escálala («Escalada») y avisa a la dirección de la campaña. Todo cambio queda en la auditoría.

### 2.4 Estados del acta

| Estado | Cuándo | ¿Cuenta en resultados? |
|---|---|---|
| **REPORTADA** | El testigo la envió y la suma cuadra | No: espera validación |
| **OBSERVADA** | Hay una alerta crítica al enviarla, la IA encontró diferencias o un coordinador la observó | No |
| **VALIDADA** | Un coordinador la validó | **Sí** |

### 2.5 Alertas y qué hacer con cada una

| Código | Gravedad | Significado | Acción |
|---|---|---|---|
| `SUMA_INVALIDA` | Crítica | Candidatos + nulos + no marcados ≠ sufragantes | **Primero revisa las Observaciones:** si la diferencia es igual al `VOTO EN BLANCO` anotado por el testigo y la foto lo confirma, valida el acta. **[Cambia con la Fase G: se agrega la casilla del voto en blanco]** Si no, compara con la foto. Si el error es de digitación, observa y pide la corrección. Si el E-14 físico no cuadra, documéntalo en el comentario |
| `VOTOS_SUPERAN_SUFRAGANTES` | Crítica | Hay más votos que sufragantes | Igual que la anterior; es posible material de reclamación |
| `DISCREPANCIA_IA` | Crítica | La IA leyó cifras distintas a las digitadas | Mira la foto. Decide tú: la IA también se equivoca |
| `DISCREPANCIA_IA_DUDOSA` | Advertencia | La IA leyó cifras distintas, pero su propia lectura no cuadra (la suma de casillas no da el total): probablemente leyó mal un dígito | No es un error del testigo hasta que lo compruebes. Mira la foto; el acta no se observa sola |
| `MESA_NO_COINCIDE_FOTO` | Crítica | El encabezado de la foto es de otra mesa | Llama al testigo: foto equivocada o mesa equivocada |
| `MESA_DUPLICADA` | Advertencia | Ya hay un acta validada para esa mesa y cargo | Revisa cuál es la correcta; no valides las dos |
| `ACTA_ILEGIBLE` | Advertencia | Foto mala, más del 20 % de casillas sin leer, o la IA no pudo leer | Revisión manual. Si no se lee, pide otra foto |
| `ENMENDADURA_DETECTADA` | Advertencia | Hay tachones en el E-14 | Revisa con cuidado; posible reclamación |

**Resolver una alerta.** En `/dia-d/acta/{id}`, cada alerta abierta tiene un botón **Resolver**. Se abre un cuadro donde debes escribir una **nota obligatoria de al menos 10 caracteres** (por ejemplo: "Se confirmó con el testigo por llamada; la foto coincide con lo digitado") y guardar. La alerta queda marcada como resuelta con **quién la resolvió, cuándo y la nota**, y esa acción queda en la auditoría. Una alerta resuelta no se puede volver a resolver. Solo coordinación (permiso de validar actas) puede hacerlo. Resolver una alerta no cambia el estado del acta: valida u observa el acta aparte.

**Consultar la auditoría.** Quien tiene el permiso de auditoría (administrador de campaña) ve el ítem **Auditoría** en el menú (`/auditoria`): tabla de 50 registros por página con fecha, usuario, acción, entidad e id; filtros por rango de fechas, usuario, acción y entidad; y el detalle de cada registro se despliega al hacer clic. Es **solo lectura**: nadie puede modificar ni borrar lo registrado. Las importaciones masivas (DIVIPOL y testigos) dejan una entrada al iniciar y otra al terminar, con el archivo y los conteos de creados, actualizados y errores.

### 2.5b Autenticidad del E-14 (anti-fraude)

Cada E-14 trae un código QR en la esquina superior izquierda. Cuando llega un acta, un proceso en segundo plano (cola `autenticidad`) lee el QR de cada foto, calcula su huella, revisa el EXIF y el lugar de captura, y deja el resultado en el bloque **Autenticidad** de `/dia-d/acta/{id}`. El resumen y la lista filtrable están en **Día D > Autenticidad E-14** (`/dia-d/autenticidad`). Estas alertas **solo las ve quien valida actas**: ni el testigo ni la ruta pública las muestran.

| Código | Gravedad | Significado | Acción |
|---|---|---|---|
| `QR_NO_DETECTADO` | Advertencia | Ninguna foto del acta tiene un QR legible | Suele ser una foto recortada o borrosa: pide otra con la esquina superior izquierda visible |
| `QR_INVALIDO` | Crítica | Hay un QR pero no tiene el formato oficial (base64 de 32 bytes) | Posible formulario falso: compara con el E-14 publicado y llama al testigo |
| `QR_DUPLICADO_OTRA_MESA` | Crítica | El QR (formulario) ya estaba en el acta de otra mesa u otra corporación | Acta copiada o reutilizada: el detalle dice cuál es la otra mesa; revisa las dos |
| `QR_CAMBIA_EN_MESA` | Crítica | Otra foto o versión de la misma mesa y corporación trae un formulario distinto | Posible sustitución del formulario: pide las dos copias físicas |
| `FOTO_DUPLICADA` | Crítica | La foto es idéntica (o casi, aunque reescalada) a la de otra mesa | Foto reutilizada: no valides hasta hablar con el testigo |
| `FOTO_EDITADA` | Advertencia | El EXIF dice que la foto pasó por un editor (Photoshop, Snapseed, etc.) | Revisa la foto con cuidado; no prueba fraude por sí sola |
| `FOTO_FUERA_DE_JORNADA` | Advertencia | La foto se tomó fuera del día de la elección (00:00 a 06:00 del día siguiente) | Pregunta al testigo; puede ser un reloj mal puesto |
| `FOTO_ANTIGUA` | Advertencia | La foto se tomó (o se guardó en el teléfono) más de 12 h antes del envío, o antes de que empezara la jornada | Pregunta al testigo; puede ser un envío tardío tras quedarse sin señal, o una foto vieja reutilizada |
| `CAPTURA_LEJOS_DEL_PUESTO` | Advertencia | El GPS del envío está a más de 500 m del puesto | Puede ser que enviara después de salir; confirma con el testigo |
| `E14_NO_COINCIDE_OFICIAL` | Crítica | El QR de la foto no es el del formulario que la Registraduría publicó para esa mesa | La foto no es del formulario oficial: reclamación |
| `VOTOS_DIFIEREN_PUBLICACION` | Crítica | Los votos digitados no coinciden con el E-14 publicado (leído con IA) | Verifica contra el PDF oficial; si es real, hay alteración entre la mesa y la publicación: insumo para reclamación |

**Los metadatos de la foto los aporta el teléfono y son indicios, no prueba.** La app del testigo recomprime cada foto antes de enviarla y en ese paso se pierde el EXIF. Por eso, *antes* de comprimir, la app lee del archivo original la fecha de captura, el programa (`Software`), la marca y el modelo, el GPS si lo trae, la fecha de modificación del archivo y si la foto se tomó con la cámara o se eligió de la galería, y lo envía junto al acta. Las alertas `FOTO_EDITADA`, `FOTO_FUERA_DE_JORNADA` y `FOTO_ANTIGUA` usan primero el EXIF del archivo guardado si lo trae y, si no, esos metadatos declarados por el teléfono (el detalle de la alerta dice cuando vienen del teléfono). Quien controle el teléfono o la petición puede alterarlos o borrarlos: una foto sin alerta no está "verificada", y una alerta sola no prueba fraude; sirve para decidir qué actas revisar primero. Si los metadatos no llegan o vienen mal formados se ignoran y el acta se recibe igual. El límite de 12 h de `FOTO_ANTIGUA` se cambia con `AUTENTICIDAD_FOTO_ANTIGUA_HORAS`.

Las alertas críticas pasan el acta a **OBSERVADA**. Se resuelven igual que las demás (nota obligatoria).

**Qué NO prueba.** El QR es una firma de la Registraduría que **no se puede verificar** sin su clave: el sistema detecta formatos inválidos, reutilización y sustitución de formularios, no certifica criptográficamente que el QR sea auténtico. La **originalidad se confirma cotejando con el E-14 publicado** (sección 2.9). Las fotos que la PWA recomprime pierden el EXIF: `FOTO_EDITADA` y `FOTO_FUERA_DE_JORNADA` solo saltan con fotos que llegan con EXIF (por ejemplo, las subidas por coordinación).

### 2.5c Anomalías y conciliación de resultados (Fase K)

Páginas `/dia-d/anomalias` y `/dia-d/conciliacion` (menú Día D). Las ve quien tiene `diad.tablero.view` o `diad.actas.validate`; cambiar el estado de una anomalía exige `diad.actas.validate`. **Son indicios para revisión humana: no prueban fraude, no usan IA y nunca cambian el resultado del preconteo.** Se recalculan solas cuando entra o cambia un acta (cola `anomalias`) y por una pasada completa cada 5 minutos.

| Anomalía | Severidad | Qué significa y cómo revisarla |
|---|---|---|
| Participación imposible | Crítica | Sufragantes o votos en urna mayores que los votantes habilitados de la mesa. Compare la foto: suele ser un error de digitación. También sale como alerta del acta y la pasa a OBSERVADA. |
| Participación atípica | Advertencia | Participación fuera del rango robusto de las demás mesas del puesto (mediana ± 3,5 MAD, mínimo 4 mesas comparables y 10 puntos de diferencia) o superior al 95 %. |
| Concentración extrema | Advertencia | Un candidato con 90 % o más de los votos válidos en una mesa de 30 votos o más, salvo que el resto del puesto muestre el mismo patrón. |
| Candidato con cero votos atípico | Advertencia | Un candidato sin votos en la mesa que promedia 15 % o más en el resto del puesto. |
| Resultados clonados | Crítica | Dos o más mesas del municipio con exactamente los mismos votos (candidatos, blanco, nulos y no marcados) y 20 votos o más: indicio de copia. Alerta en ambas actas. |
| Nulos altos / No marcados altos | Advertencia | Nulos por encima del 6 % o no marcados por encima del 5 % de la urna. |
| Diferencia entre fuentes | Crítica | El digitado vigente, una versión de otro testigo, la lectura de IA y el E-14 oficial no coinciden en alguna casilla (se listan en la conciliación). Alerta en el acta. |
| Último dígito sospechoso | Informativa (municipio) | El dígito de las unidades de los votos por candidato no es uniforme (chi-cuadrado, p < 0,001, mínimo 100 observaciones). **Es un indicio débil**: los testigos redondean y con pocas observaciones es inestable. |

Cómo revisar: abra el acta desde la fila, compare con la foto y cambie el estado con una nota de al menos 10 caracteres (queda en la auditoría): *revisada* (se miró, sin conclusión), *descartada* (falsa alarma), *confirmada* (hay que actuar, p. ej. reclamación). Una anomalía descartada o confirmada no se reabre sola, salvo que llegue un acta vigente nueva. Lo que ya no se cumple y sigue abierta desaparece. Los umbrales se ajustan con las variables `ANOMALIAS_*` del `.env`.

La conciliación por mesa y cargo dice si todas las fuentes con dato coinciden (*conciliada*), si solo hay una (*una fuente*) o si alguna casilla difiere (*discrepante*, con los valores de cada fuente). Una casilla que la IA no leyó o marcó dudosa no discrepa. Las versiones anteriores del mismo testigo son correcciones suyas y no cuentan como discrepancia. Ambas páginas se exportan a Excel.

### 2.6 Lectura automática con IA

- Es un **segundo lector**: compara la foto con lo digitado. **No reemplaza la validación humana.**
- Corre en segundo plano unos segundos o minutos después del envío. Si la IA está apagada, caída o sin presupuesto, **la recepción de actas sigue funcionando normal**; solo falta la comparación automática. El tablero muestra un aviso cuando se agota el presupuesto diario.

### 2.7 Configurar el proveedor de IA (administrador)

Pantalla: **Ajustes de IA** (`/ajustes/ia`), solo con el permiso `ajustes.ia` (administrador de campaña y super administrador).

1. Defina `APP_KEY` en el `.env` (ver `.env.example`). Sin ella no se pueden guardar claves, porque se guardan **cifradas**.
2. Elija un proveedor (Anthropic directo, OneProvider o uno nuevo con su URL base `https://...`) y escriba su clave. La clave no vuelve a mostrarse: solo sus últimos 4 caracteres. Dejar el campo vacío conserva la clave actual.
3. **Guardar proveedor**, luego **Cargar modelos** (consulta el endpoint de modelos del proveedor, caché de 10 minutos) y elija el modelo. Ajuste los precios por millón de tokens: sirven para calcular el costo y el tope diario.
4. **Probar conexión**: confirma la clave y, si el proveedor lo ofrece (OneProvider), muestra el saldo.
5. **Activar este proveedor**. Para leer el E-14 solo sirven proveedores con formato **Anthropic**; con uno de formato OpenAI la lectura queda deshabilitada y la pantalla lo explica.
6. En "Lectura del E-14" marque habilitada y fije el tope diario en USD (0 = sin tope).

Notas: lo guardado en Ajustes tiene prioridad sobre el `.env`; sin nada guardado todo funciona como antes. En OneProvider la URL base es `https://api.oneprovider.dev` (sin `/v1`) con formato Anthropic. Si el proveedor no soporta el respaldo beta o la salida estructurada, desmarque esas capacidades: la lectura sigue funcionando sin ellas. Cada cambio queda en la auditoría (sin la clave). Pruebe siempre con una sola foto antes del Día D, porque cada lectura cuesta dinero.

---

### 2.7b Qué hacer si cae el proveedor de IA

Qué verás: una **alerta roja en el tablero `/dia-d`** ("La lectura de actas con IA está degradada") y, en `/ajustes/ia`, el proveedor principal en estado **abierto** con su último error. Mientras tanto **los testigos siguen reportando y los coordinadores validando**: solo se retrasa el segundo lector.

Qué hace el sistema solo:
1. Ante un error del proveedor (red, tiempo de espera, 429, 5xx) reintenta una vez y pasa al **proveedor de respaldo** (Ajustes > IA > Continuidad). La lectura queda marcada con el proveedor que la hizo.
2. Tras 5 fallos en 2 minutos "abre el cortacircuitos" del principal 3 minutos (se usa directo el respaldo) y después prueba una llamada; si responde, vuelve a usarlo.
3. Si **todos** los proveedores caen, las fotos quedan **pendientes** en la cola y se reintentan solas cada 2 minutos hasta 6 horas; ningún acta se rechaza ni se pierde. Pasadas 6 horas la lectura queda fallida y el acta pasa a revisión humana.

Qué hacer tú:
- Si hay respaldo y funciona: nada urgente; avise al administrador para revisar el principal después.
- Si **no hay respaldo disponible** (alerta "sin respaldo"): en `/ajustes/ia` active otro proveedor o agregue uno a la cadena de respaldo (con su clave y modelo) y pulse **Restablecer** en el cortacircuitos cuando el original vuelva. Las lecturas pendientes se completan solas.
- Si el estado dice **clave inválida** (401/403): reescriba la clave del proveedor; el sistema ya pasó al respaldo.
- Si la cola de IA supera el umbral (50): confirme que el worker de la cola `ia` está corriendo; si hay acumulación sostenida, **revise las actas a mano** (el tablero y las alertas siguen funcionando sin IA).
- Verifique los **precios por modelo** en Ajustes > IA: con un modelo sin precio, el costo se marca "desconocido" y el tope diario se cuenta con una estimación alta, por lo que puede agotarse antes de lo esperado.
- `/api/health` informa `ia.estado` (`ok`, `degradado`, `caido`, `deshabilitada`) para el monitoreo externo.

### 2.8 Abogados y apoderados: reclamaciones ante jurados

Rol requerido: `juridico` (también `coordinador` y `administrador`). El abogado ve las reclamaciones y las incidencias, y solo gestiona las reclamaciones.

1. Entra a **Día D > Reclamaciones** (`/dia-d/reclamaciones`). Las que **no tienen respuesta del jurado** salen primero. Filtra por estado, respuesta del jurado, causal o municipio.
2. Abre una reclamación: hechos, petición, causal, la **foto del escrito recibido por los jurados**, el acta vinculada (con sus votos y su revisión) y el historial.
3. Asígnate como abogado, actualiza la respuesta del jurado y si se hizo recuento, y escribe la **nota jurídica**. Estados: abierta, en revisión jurídica, escalada y cerrada (cerrar exige la nota jurídica).
4. **Exportar:** «Exportar a Excel» baja el listado filtrado (mesa, puesto, municipio, causal, hechos, petición, respuesta del jurado, estado, abogado). «Ficha en PDF» baja la ficha de esa reclamación para el expediente, con los datos de la mesa, el acta, las fotos en miniatura y el historial.
5. Esta herramienta no presenta nada ante las comisiones escrutadoras: es el insumo para quien lo haga.

---

### 2.9 Importar y cotejar los E-14 publicados por la Registraduría

La noche de las elecciones la Registraduría publica los E-14 en PDF (copia de divulgación). Con los PDF descargados en una carpeta (se conservan los nombres originales, p. ej. `E14_GOB_X_40_001_001_01_001_X_XXX.pdf`: corporación, departamento, municipio, zona, puesto y mesa, con códigos de la Registraduría), **la DIVIPOL ya debe estar importada**:

```bash
php scripts/cotejar-e14-oficial.php --directorio="RUTA/divulgacion/GOB"            # solo el QR: sin costo
php scripts/cotejar-e14-oficial.php --directorio="RUTA/divulgacion/ALC" --corporacion=ALC --leer-ia --confirmar-costo
```

- Sin `--leer-ia` solo se lee el QR y se compara la **huella del formulario** con la de las fotos de los testigos (`E14_NO_COINCIDE_OFICIAL`). No tiene costo.
- Con `--leer-ia --confirmar-costo` se leen además los votos del PDF oficial con el lector de IA (**cuesta una llamada por PDF**; `--leer-ia` solo no hace nada) y se comparan casilla a casilla con lo digitado (`VOTOS_DIFIEREN_PUBLICACION`). La lectura es de IA: confirma siempre contra el PDF.
- Es idempotente: se puede repetir (por ejemplo, al llegar nuevos PDF). Un PDF ya leído no se vuelve a leer con IA. Las actas que lleguen **después** de importar el oficial también se cotejan solas.
- Un PDF cuya imagen no se puede extraer se informa y se omite; los códigos que no existan en la base se cuentan como "mesa_no_encontrada".

## Parte 3: Administrador de la instalación

### 3.1 Checklist del día anterior

- [ ] Backup completo (base de datos y carpeta de actas) **y prueba de restauración** (ver `DESPLIEGUE-VPS.md`).
- [ ] Snapshot del VPS. Si se planificó, subir el plan de CPU y RAM para la jornada.
- [ ] Workers activos con reinicio automático en las tres colas (`plataforma-worker@mensajes`, `plataforma-worker@importaciones`, `plataforma-worker@autenticidad` y `plataforma-worker@ia-1`...`ia-N`; equivalen a `scripts/worker.php --cola=mensajes|importaciones|autenticidad|ia`).
- [ ] Si se usa la IA:
  - `ANTHROPIC_E14_HABILITADA=true`.
  - Clave cargada en `.env`.
  - **`ANTHROPIC_E14_PRESUPUESTO_USD_DIA` con un valor mayor que 0**, porque 0 significa sin tope.
- [ ] Migraciones al día: `php scripts/migrar.php`.
- [ ] Todos los testigos tienen asignación, y hay cobertura revisada por municipio y puesto.
- [ ] Usuarios coordinadores creados con el rol `coordinador`.
- [ ] Espacio en disco suficiente para las fotos: unos 3 MB por acta como referencia conservadora.

### 3.2 Durante la jornada

- Vigila el worker: si se detiene, las lecturas de IA se acumulan, pero **la recepción no se afecta**.
- Vigila el disco y la carga del VPS.
- Si el servidor cae, las actas quedan guardadas en los celulares y se reenvían al volver. Avisa a los coordinadores para que los testigos **dejen la app abierta** cuando el servicio vuelva.

### 3.3 Después de la jornada

- Backup final de la base de datos y de las actas, con copia fuera del VPS.
- Exporta los reportes necesarios.
- Si se subió el plan del VPS, bájalo.
- Conserva los originales según la política de retención acordada con la campaña (Ley 1581).

---

## Anexo: contactos de la jornada (llenar por campaña)

| Rol | Nombre | Teléfono |
|---|---|---|
| Coordinador general | | |
| Soporte técnico | | |
| Administrador del VPS | | |
