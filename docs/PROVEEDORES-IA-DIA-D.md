# Proveedores de IA para el Día D: Anthropic, Amazon Bedrock y Google Vertex AI

Guía paso a paso para dejar configurada la lectura de actas E-14 con **Claude Sonnet 5.5** (`claude-sonnet-5-5`) y con **conmutación automática** entre proveedores, sin tocar código.

Decisión vigente: **principal = API oficial de Anthropic**; **respaldo = Claude Sonnet 5.5 en Amazon Bedrock**; **Vertex AI = alternativa** que se puede poner en la cadena o en lugar de Bedrock si se desconfía de AWS. Cambiar de uno a otro es solo configuración (Ajustes > IA o `scripts/configurar-ia.php`).

Convención de este documento: lo marcado **[NO VERIFICADO]** no se pudo comprobar con el SDK instalado ni con la documentación local; hay que confirmarlo en la consola del proveedor antes del Día D. No se hizo ninguna llamada real a Anthropic, AWS ni Google al construir esta función.

---

## 0. Cómo funciona la cadena de respaldo

- La lectura de cada acta empieza por el **proveedor activo**. Si falla por algo transitorio (red, tiempo de espera, 408, 409, 429, 5xx, 529 sobrecargado) se reintenta una vez y pasa al **siguiente proveedor de la cadena**.
- Si un proveedor rechaza las credenciales (401/403) o está mal configurado, se **abre su cortacircuitos**, queda una alerta en el registro y la auditoría y se pasa al siguiente.
- Si el proveedor responde pero la lectura no sirve (400, JSON inválido, `max_tokens`) **no se conmuta**: otro proveedor no lo arreglaría.
- Si caen todos, la lectura queda pendiente y se reintenta; el acta del testigo nunca se rechaza.
- Cada lectura guarda qué proveedor la hizo, con qué modelo, si fue conmutada y el detalle de intentos.

La cadena se arma en **Ajustes > IA > Continuidad**: el proveedor activo va primero y los demás se ordenan con Subir/Bajar. Solo pueden estar en la cadena proveedores con formato **Anthropic, Amazon Bedrock o Google Vertex AI** (los tres hablan la Messages API de Claude); el formato OpenAI no.

### Qué funciones tiene cada proveedor

| Función | API de Anthropic | Amazon Bedrock | Google Vertex AI |
|---|---|---|---|
| Salida estructurada (`output_config`, esquema JSON) y esfuerzo (`effort`) | Sí | Sí | Sí |
| Respaldo del servidor entre modelos (beta `server-side-fallback`) | Sí | **No** (se desactiva solo) | **No** (se desactiva solo) |
| Consulta de saldo | Según el proveedor | **No** (se ve en la consola de AWS) | **No** (se ve en la consola de Google Cloud) |
| Lista de modelos por API (botón "Cargar modelos") | Sí | **No**: lista fija | **No**: lista fija |
| URL base editable | Sí (validada contra SSRF) | **No**: el host sale de la región | **No**: el host sale de la región |

Fuente: tabla de disponibilidad por plataforma de la referencia oficial de la API de Claude (`platform-availability.md`: "Structured outputs", "Adaptive thinking / effort", "Server-side fallbacks", "Models API") y código del SDK `anthropic-ai/sdk` v1.17.0 instalado (`src/Bedrock`, `src/Vertex`).

---

## 1. Antes de empezar (una vez por servidor)

1. Tener `APP_KEY` en el `.env` del servidor: sin ella no se pueden guardar credenciales cifradas.
2. Actualizar dependencias: se agregaron `aws/aws-sdk-php` y `google/auth` a `composer.json` (los clientes de Bedrock y Vertex del SDK los exigen). En el servidor: `composer install --no-dev --optimize-autoloader` (el script de actualización ya lo hace).
3. Aplicar la migración `2026_12_08_130_proveedores_nube.sql` (la aplica el instalador / script de actualización). Es no destructiva.
4. Los secretos **nunca** se pasan por argumento de línea de comandos ni se escriben en el `.env`: van por variables de entorno del momento o por la pantalla de Ajustes, y se guardan **cifrados** en la base.

---

## 2. (a) API oficial de Anthropic (principal)

1. Crear la cuenta en <https://console.anthropic.com> y verificar el correo.
2. **Cargar saldo** en Billing (Plans & Billing > créditos). La API se cobra por uso a saldo prepago; sin saldo responde con error de saldo insuficiente y la cadena conmuta al respaldo. Cargue con margen para el Día D (ver estimación en la sección 6) y active la recarga automática si la consola la ofrece.
3. **Niveles de uso y límites de peticiones (rate limits)**: la cuenta sube de nivel según lo gastado/depositado y cada nivel tiene un tope de peticiones y tokens por minuto. Revise en la consola (Settings > Limits) el límite de su nivel para `claude-sonnet-5-5` y compárelo con el ritmo esperado del Día D (miles de actas en pocas horas). **[NO VERIFICADO]** los umbrales exactos de cada nivel: cambian y no están en la documentación local; si el límite es bajo, escale la cuenta con tiempo (suele requerir un depósito acumulado) o pida un aumento de límite a Anthropic.
4. **Crear una clave por servidor/campaña** (Settings > API keys > Create key), idealmente dentro de un **Workspace** propio de la campaña con **límite de gasto mensual** (Workspace > Limits). Así una clave filtrada no puede gastar más que ese tope. Nombre sugerido: `campana-<nombre>-<servidor>`.
5. Registrarla en el servidor (no queda en el historial: se lee de la variable de entorno):

   ```bash
   cd /var/www/plataforma
   IA_API_KEY='sk-ant-...' php scripts/configurar-ia.php \
       --nombre="Anthropic API" --base-url=https://api.anthropic.com \
       --modelo=claude-sonnet-5-5 --activar
   ```

   (o desde Ajustes > IA > Nuevo proveedor, formato Anthropic, URL `https://api.anthropic.com`).
6. Poner el **tope diario de gasto** en Ajustes > IA > Lectura del E-14 (USD por día; 0 = sin tope) y dejar la lectura habilitada.

---

## 3. (b) Amazon Bedrock (respaldo)

Se usa con **credenciales de un usuario IAM** (Access Key ID + Secret Access Key), firmadas con SigV4. El host se arma con la región: no hay URL libre.

### Dos endpoints (campo "Endpoint de Bedrock" / `--endpoint`)

| Endpoint | Host | Modelo | Notas |
|---|---|---|---|
| `mantle` (por defecto) | `bedrock-mantle.<región>.api.aws/anthropic` | `anthropic.claude-sonnet-5-5` | Messages API nativa de Claude en Bedrock. Es el que muestra el README oficial del SDK de PHP. |
| `runtime` | `bedrock-runtime.<región>.amazonaws.com` | `anthropic.claude-sonnet-5-5`, o el **perfil de inferencia** `us.anthropic.claude-sonnet-5-5` / `global.anthropic.claude-sonnet-5-5` | InvokeModel clásico de Bedrock. |

**[NO VERIFICADO]** cuál de los dos endpoints (y si hace falta un perfil de inferencia regional) acepta Claude Sonnet 5.5 en **su** cuenta y región: depende de la disponibilidad del modelo. La documentación local confirma el prefijo `anthropic.` y los perfiles `us.` / `global.` para Bedrock, pero no la tabla de regiones del modelo. El botón **Probar conexión** (llamada mínima) lo comprueba en un minuto; si uno falla pruebe el otro.

### Pasos

1. En la consola de AWS elija la **región** (por ejemplo `us-east-1`) y abra Amazon Bedrock.
2. **Habilitar el acceso al modelo** Claude Sonnet 5.5 en esa región (Bedrock > Model access / Modelos disponibles; la primera vez de Anthropic en una cuenta puede pedir un formulario de caso de uso). **[NO VERIFICADO]** el flujo exacto de la consola actual: AWS lo cambia con frecuencia.
3. **Crear un usuario IAM solo para esto** (IAM > Users > Create user, sin acceso a la consola) y asociarle una política **mínima**. No use el usuario raíz ni uno con permisos amplios.

   Política para el endpoint `runtime` (solo invocar ese modelo; reemplace `<ID_CUENTA>` por los 12 dígitos de su cuenta de AWS):

   ```json
   {
     "Version": "2012-10-17",
     "Statement": [
       {
         "Sid": "InvocarSoloClaudeSonnet55",
         "Effect": "Allow",
         "Action": ["bedrock:InvokeModel"],
         "Resource": [
           "arn:aws:bedrock:*::foundation-model/anthropic.claude-sonnet-5-5",
           "arn:aws:bedrock:us-east-1:<ID_CUENTA>:inference-profile/us.anthropic.claude-sonnet-5-5",
           "arn:aws:bedrock:us-east-1:<ID_CUENTA>:inference-profile/global.anthropic.claude-sonnet-5-5"
         ]
       }
     ]
   }
   ```

   Un perfil de inferencia reparte la llamada entre regiones: si usa `us.` o `global.`, el permiso sobre el `foundation-model` debe cubrir todas las regiones de destino (por eso el `*` en la región de ese ARN). **[NO VERIFICADO]** los ARN exactos de los perfiles de Sonnet 5.5: cópielos de Bedrock > Cross-region inference de su consola.

   Para el endpoint `mantle` la acción IAM es distinta de `bedrock:InvokeModel`. **[NO VERIFICADO]** el nombre de la acción y del recurso (el servicio de firma es `bedrock-mantle`). Si la primera llamada responde 403 `AccessDenied`, el mensaje de AWS nombra la acción que falta: agréguela a la política, limitada a ese recurso. Hasta confirmarlo, el endpoint `runtime` con la política de arriba es el camino con permisos documentados.
4. Crear la **Access Key** del usuario (IAM > Users > Security credentials > Create access key > "Application running outside AWS") y copiar el Access Key ID y el Secret Access Key (el secreto solo se muestra una vez).
5. Registrar en el servidor (las credenciales van por variables de entorno, jamás por argumento):

   ```bash
   AWS_ACCESS_KEY_ID='AKIA...' AWS_SECRET_ACCESS_KEY='...' php scripts/configurar-ia.php \
       --nombre="Claude en Bedrock" --formato=bedrock --region=us-east-1 \
       --modelo=anthropic.claude-sonnet-5-5 --endpoint=mantle --respaldo
   ```

   - Credenciales temporales (STS): agregue `AWS_SESSION_TOKEN='...'`.
   - `--respaldo` lo deja en la cadena (al final, o donde ya estaba); `--prioridad=1` lo pone de primero entre los respaldos.
   - Repetir el comando sin las variables de entorno no cambia nada y conserva las credenciales guardadas.
   - También se puede crear en Ajustes > IA > Nuevo proveedor > formato "Claude en Amazon Bedrock".
6. Pulsar **Probar conexión** en Ajustes > IA (hace una llamada de unos pocos tokens; cuesta una fracción de centavo). Si dice que el modelo respondió, quedó listo.
7. En AWS conviene crear un **AWS Budgets** con alerta (Billing > Budgets) para ver el gasto de Bedrock, porque la plataforma no consulta saldo en AWS.

---

## 4. (c) Google Cloud Vertex AI (alternativa)

1. En la consola de Google Cloud elija (o cree) un **proyecto** y anote su **id** (por ejemplo `mi-campana-2027`), con la facturación activa.
2. Habilitar la API **Vertex AI** (`aiplatform.googleapis.com`) en el proyecto.
3. En **Vertex AI > Model Garden** busque **Claude Sonnet 5.5** y habilítelo (aceptar los términos de Anthropic). **[NO VERIFICADO]** el flujo exacto y en qué regiones está disponible Sonnet 5.5; `global` es la región por defecto que usa el README oficial del SDK, y también existen `us`, `eu` y regiones concretas (`us-east5`, `europe-west1`, ...).
4. **Crear una cuenta de servicio solo para esto** (IAM y administración > Cuentas de servicio) y darle el rol **mínimo** que permita invocar modelos de Vertex: normalmente **Usuario de Vertex AI** (`roles/aiplatform.user`) en ese proyecto. **[NO VERIFICADO]** que sea el rol más estrecho posible; si quiere afinar más, un rol personalizado con el permiso `aiplatform.endpoints.predict`. No use roles de Propietario ni Editor.
5. En esa cuenta: Claves > Agregar clave > Crear clave nueva > **JSON**. Se descarga un archivo; guárdelo fuera de la carpeta web, con permisos `600`.
6. Registrar en el servidor: el script **lee el archivo y guarda su contenido cifrado** en la base; **no guarda la ruta**. Después puede borrar el archivo del servidor.

   ```bash
   GOOGLE_APPLICATION_CREDENTIALS=/root/cuenta-servicio.json php scripts/configurar-ia.php \
       --nombre="Claude en Vertex" --formato=vertex --region=global \
       --modelo=claude-sonnet-5-5 --respaldo
   ```

   - `--proyecto=<id>` es opcional: si falta se toma el `project_id` del JSON.
   - En Ajustes > IA se pega el contenido del JSON en el campo "JSON de la cuenta de servicio" (queda cifrado y no vuelve a mostrarse).
7. Pulsar **Probar conexión** (llamada mínima). El token OAuth lo pide el servidor a `oauth2.googleapis.com` con límite de tiempo.
8. Crear una **alerta de presupuesto** en Facturación de Google Cloud.

---

## 5. (d) Orden recomendado de la cadena

1. **Principal (activo): API oficial de Anthropic** con `claude-sonnet-5-5`. Es el camino más directo y con todas las funciones.
2. **Respaldo 1: Claude Sonnet 5.5 en Amazon Bedrock.**
3. **Respaldo 2 (opcional): Claude Sonnet 5.5 en Vertex AI.** Útil si se quiere un tercer proveedor independiente o si se decide no usar AWS (en ese caso Vertex pasa a ser el respaldo 1).

Para cambiar el orden sin código: Ajustes > IA > Continuidad (Subir/Bajar y "Guardar cadena de respaldo"), o `--respaldo --prioridad=N` en el script. Para dejar de usar un proveedor: quitarlo de la cadena o deshabilitarlo.

Recomendaciones:

- Use **cuentas y facturación distintas** para cada proveedor: la gracia de la cadena es que un fallo de uno no arrastre a los demás.
- Los precios de Bedrock/Vertex se calculan con el precio de lista de `claude-sonnet-5-5` (2 USD de entrada y 10 USD de salida por millón de tokens); el sistema reconoce los ids `anthropic.claude-sonnet-5-5`, `us.…`, `global.…`, ARN y `@versión`. **[NO VERIFICADO]** que Bedrock/Vertex cobren exactamente el precio de lista (un perfil regional puede llevar recargo): confírmelo en la página de precios de cada nube y, si difiere, fije el precio real en Ajustes > IA > Precios por modelo (proveedor + modelo); esa sobrescritura gana.
- Datos personales: la foto del acta viaja al proveedor que lea esa acta. Confirme que los términos de cada nube (retención y uso de datos) sean aceptables para su campaña.

---

## 6. (e) Prueba previa al Día D y costo

### Prueba previa (en una fecha sin elecciones, nunca el Día D)

1. Con cada proveedor: **Probar conexión** en Ajustes > IA. Debe decir que el modelo respondió. Es la única forma de validar credenciales, región, modelo y permisos de verdad.
2. Leer una acta de prueba con cada proveedor poniéndolo temporalmente como activo, y comprobar que el JSON sale completo (esquema estricto) y que el costo se registra.
3. **Simular la caída del principal** en un entorno de pruebas: ponga una clave inválida al principal (da 401 y activa el cortacircuitos) o corte su acceso de red, y verifique que la lectura se hace con el respaldo, que queda marcada como **conmutada** y que hay una alerta en la auditoría. Restaure la clave y pulse "restablecer" en el cortacircuitos.
4. Repetir con el respaldo 1 caído para comprobar que pasa al respaldo 2.
5. Revisar los topes: gasto diario máximo en Ajustes > IA, límite de gasto del Workspace de Anthropic, alertas de presupuesto de AWS y Google.
6. Confirmar que `php tests/run.php` pasa en el servidor de pruebas (las pruebas de esta función usan transporte simulado; no gastan nada).

### Estimación de costo (Arauca: unas 3.500 actas)

A 2 USD de entrada y 10 USD de salida por millón de tokens, una lectura de acta con el mosaico de imágenes cuesta aproximadamente **0,02 a 0,04 USD** (rango de planificación del proyecto, **[NO VERIFICADO]** con una medición propia en esta guía: el costo real depende de los tokens de entrada de las imágenes del mosaico y de la salida; mídalo con el simulacro de lecturas reales antes del Día D).

| Escenario | Costo por acta | 3.500 actas |
|---|---|---|
| Bajo | 0,02 USD | 70 USD |
| Medio | 0,03 USD | 105 USD |
| Alto | 0,04 USD | 140 USD |
| Alto con relectura de la mitad de las actas (+50 %) | 0,06 USD | 210 USD |

Con la política "solo con alertas" o "alertas y muestra" el costo baja en proporción a las actas que se lean. **Carga recomendada**: el escenario alto con relectura más un margen del 50 % (unos **300 USD** por proveedor que pueda tener que leer todo). El costo real queda registrado por lectura y por proveedor; vigílelo la primera hora del Día D. Estas cifras son estimaciones, no un precio garantizado.

---

## 7. Seguridad (resumen)

- Las credenciales (clave de API, Access Key/Secret, JSON de cuenta de servicio) se guardan **cifradas** con `APP_KEY`; nunca salen en las respuestas de la API, los listados, la auditoría, los registros ni los mensajes de error (los errores del SDK se limpian de firmas, tokens y claves).
- En pantalla y en `--listar` solo se ve la etiqueta no secreta: los **últimos 4 del Access Key ID** o el **`client_email`** de la cuenta de servicio.
- Región y proyecto se validan con patrones estrictos y el host de Bedrock/Vertex se arma solo con ellos (no hay URL libre). El `token_uri` del JSON de Google se descarta y se usa siempre el oficial.
- Rotación: si una credencial pudo filtrarse, cree otra en la consola del proveedor, regístrela (la anterior se reemplaza) y revoque la vieja.

## 8. Limitaciones conocidas

- Bedrock y Vertex no ofrecen consulta de saldo, ni lista de modelos por API, ni el respaldo beta del servidor (`fallbacks`): la conmutación entre proveedores la hace la propia plataforma (la cadena de esta guía).
- Con `aws/aws-sdk-php` cada instalación pesa unos 70 MB más en `vendor/`.
- El SDK de Vertex pide el token OAuth sin límite de tiempo propio; la plataforma lo envuelve con uno (20 s).
- Cambiar el formato de un proveedor existente entre Anthropic, Bedrock y Vertex no se permite: cree otro proveedor.
