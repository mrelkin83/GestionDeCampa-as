# Supuestos jurídicos del motor de curules: guía para el equipo jurídico

Versión del documento: 2026-12-08. Reglas del motor que se analizan: `CO-2026.12`.

Para qué sirve este documento: el motor electoral de la plataforma calcula de forma provisional las curules y los
resultados de las elecciones uninominales. En cuatro puntos aplica hoy una interpretación de la norma sobre la que no
hay certeza total. Aquí se explica cada punto con lenguaje jurídico, la cita textual que lo origina, las
interpretaciones posibles, un ejemplo numérico calculado con el motor, a quién consultar y qué hay que cambiar cuando
se tenga respuesta.

Advertencia de método: el cotejo de las citas se hizo contra los documentos oficiales descargados (Circular Única
Electoral versión 3, Instructivo de escrutinios 2023) y contra el texto consolidado de la Constitución publicado por
el Departamento Administrativo de la Función Pública (gestor normativo). El sitio de la Secretaría del Senado no
estuvo accesible durante la elaboración; las citas constitucionales deben confirmarse también allí (ver el registro
de cotejo al final).

---

## 1. Resumen ejecutivo

| Supuesto | Decisión actual del motor (clave de regla y estado) | Riesgo | Prioridad para una campaña en Arauca |
|---|---|---|---|
| **A.** Umbral general (más de 2 curules): ¿se alcanza igualando el umbral o hay que superarlo? | Basta igualar (`>=`). Clave `umbral_general`, estado **operativa** (criterio de la Registraduría) | Bajo. Solo importa si una lista queda exactamente en el umbral y además esa lista gana una curul con la cifra repartidora. Probabilidad muy baja (ver 2.4) | **Media.** Aplica a todo Concejo y Asamblea de Arauca, pero es raro; conviene resolverlo porque la respuesta es barata |
| **B.** Umbral de circunscripciones de 2 curules (30 % del cociente) | Hay que superarlo (`>`). Clave `umbral_dos_curules`, estado **literal_pendiente_juridica** | Bajo en frecuencia, alto en efecto cuando ocurre (una curul de dos) | **No aplica** a la elección territorial de 2027 (ver 3.7) |
| **C.** Curul del segundo en Alcaldía y Gobernación (Const. art. 112): ¿el cociente y el umbral se calculan con N curules o con N-1? | Con N-1 (`restantes`). Clave `curul_segundo_base`, estado **supuesto** | Medio. Cambia qué listas quedan habilitadas en 9 % a 27 % de los escenarios simulados; cambia curules en pocos, pero con corporaciones fragmentadas sí ocurre (ver 4.4) | **Alta.** Aplica en cada Concejo y en la Asamblea de Arauca cuando el segundo acepta la curul. Es la pregunta que más probablemente se presente |
| **D.** Alcaldía de Bogotá (Const. art. 323, Acto Legislativo 03 de 2019) | Base: votos válidos incluido el blanco; 40 % con `>=`; 10 puntos con `>=`. Clave `bogota`, estado **supuesto** | Alto en efecto (primera o segunda vuelta). La base de cálculo importa más que el signo de comparación | **No aplica** a Arauca (Bogotá es otra circunscripción) |

Por qué B y D no aplican a Arauca:
- **B:** el umbral del 30 % rige donde se eligen exactamente 2 miembros. En las elecciones territoriales no existe
  Concejo ni Asamblea de 2 curules (el mínimo legal de concejales es 7 y el de diputados es 11; ver 3.7). Solo
  existiría en la Cámara de Representantes de un departamento con 2 curules; Arauca elige 2 representantes (verificar el
  dato vigente), de modo que B sería relevante únicamente si la campaña participara en elecciones de Cámara, no en las
  territoriales de octubre de 2027.
- **D:** la regla de 40 % más 10 puntos es exclusiva del Alcalde Mayor de Bogotá. Alcaldes y gobernadores del resto del
  país se eligen por mayoría simple. En consecuencia, la plataforma rechaza marcar una campaña como segunda vuelta
  salvo para la Alcaldía de Bogotá (cargo de alcaldía y municipio 11001) y la Presidencia (art. 190).

Para Arauca, el orden de trabajo sugerido es C, luego A, y dejar B y D como documentación.

---

## 2. Supuesto A: umbral general (más de 2 curules)

### 2.1 Pregunta jurídica
Para Concejos, Asambleas y JAL con más de 2 curules, ¿una lista que obtiene exactamente el 50 % del cociente electoral
alcanza el umbral (`>=`, criterio operativo de la Registraduría) o hay que superarlo estrictamente (`>`, texto del
art. 263 de la Constitución)?

### 2.2 Texto normativo

**Constitución Política, art. 263 (modificado por el art. 21 del Acto Legislativo 2 de 2015)**, inciso 1:
> "(...) las curules de las Corporaciones Públicas se distribuirán mediante el sistema de cifra repartidora entre las
> listas de candidatos que superen un mínimo de votos que no podrá ser inferior al tres por ciento (3%) de los votos
> válidos para Senado de la República o al cincuenta por ciento (50%) del cuociente electoral en el caso de las demás
> Corporaciones (...)"

Estado de cotejo: **cotejado** contra la transcripción de la Circular Única Electoral (CUE v3, p. 246-247) y contra el
texto consolidado de Función Pública. **Pendiente** contra la Secretaría del Senado.

**Circular Única Electoral, versión 3 (RDE-307, Registraduría Nacional, 13 de octubre de 2023), numeral 32.11.1.3, p. 248:**
> "Las listas cuya votación no supere en votos el umbral no son tenidas en cuenta para asignación de curules. A las
> listas que obtengan o superen en votos el umbral se les aplicará la cifra repartidora para determinar si alcanzan o no
> a curules."

**CUE v3, numeral 32.11.2.2.1 (Senado), p. 249**, con la misma estructura: "Las listas cuya votación no supere en votos
el umbral, no serán tenidas en cuenta (...). Contrario sensu, las listas que obtengan o superen en votos el umbral, se
les aplicará la cifra repartidora (...)".

**Instructivo de escrutinios 2023 (Registraduría), p. 33 y p. 34:**
- p. 33: "En el caso que los votos obtenidos por las listas de candidatos no hayan superado el UMBRAL, estas no serán
  tenidas en cuenta para asignar las curules".
- p. 34: "Las listas que obtengan o superen en votos el UMBRAL, se les aplicará la cifra repartidora para determinar si
  alcanzan o no a curules."

Estado de cotejo de las tres citas: **cotejado** (texto leído en `cue.txt` e `instr2023.pdf`, páginas verificadas por
corte de página del documento).

Observación para los abogados: el mismo párrafo de la CUE y del Instructivo contiene dos formulaciones que no
coinciden en el caso del empate exacto. "No supere" deja fuera a quien iguala (quien iguala no supera). "Obtengan o
superen" deja dentro a quien iguala. La propia Registraduría resuelve la tensión en favor de `>=` al decir "contrario
sensu... obtengan o superen", pero ese es un criterio administrativo, no el texto constitucional.

### 2.3 Interpretaciones posibles

| Interpretación | Operador | Fundamento | Aplicada hoy |
|---|---|---|---|
| A-1 Operativa de la Registraduría | `>=` | CUE y Instructivo: "obtengan o superen" | **Sí** (`umbral_general`, `>=`, estado operativa) |
| A-2 Literal constitucional | `>` | Art. 263: "listas que superen un mínimo de votos" | No |

### 2.4 Impacto práctico (calculado con el motor)

Ejemplo ilustrativo (votos hipotéticos): Concejo de 7 curules (el tamaño mínimo legal), 9 listas, 14.000 votos válidos
incluidos 300 en blanco. Cociente 14.000/7 = 2.000; umbral = 50 % = 1.000 votos. La lista A obtiene exactamente 1.000.

Votos: A 1.000; B 1.800; C 1.960; D 940; E 940; F 1.720; G 1.730; H 1.840; I 1.770; blanco 300.

| | A-1 `>=` (vigente) | A-2 `>` |
|---|---|---|
| Listas habilitadas | A, B, C, F, G, H, I | B, C, F, G, H, I |
| Cifra repartidora | 1.000 | 980 |
| Curules | A 1, B 1, C 1, F 1, G 1, H 1, I 1 | A 0, B 1, **C 2**, F 1, G 1, H 1, I 1 |

Efecto: la curul de la lista A pasa a la lista C. Cambia el control de una curul de siete.

Qué tan probable es: se simularon elecciones aleatorias (distribuciones sintéticas, no datos reales).
- Que una lista quede exactamente en el umbral (igualdad exacta de votos) ocurre en aproximadamente 1 de cada 5.000
  corporaciones de 7 curules, 1 de cada 17.000 de 11 curules y 1 de cada 28.000 de 15 curules.
- Aun dado el empate exacto, la asignación solo cambia si esa lista habría ganado curul. En corporaciones de 11 y de 15
  curules, con hasta 14 listas, no se encontró ningún caso en más de 35.000 escenarios simulados con la lista
  exactamente en el umbral. En una de 7 curules cambió en 0,1 % de los casos con 6 a 9 listas y en 8 % con 6 a 12 listas.
- Conclusión: para el Concejo de Arauca (15) y la Asamblea (11) el caso es prácticamente teórico. Para concejos
  pequeños con muchas listas es raro pero posible. Nacionalmente, con más de mil concejos, no se descarta que ocurra
  alguna vez.

### 2.5 A quién preguntar y cómo
- **Consulta formal al Consejo Nacional Electoral (CNE)**, Sala Plena, por derecho de petición en la modalidad de
  consulta (Constitución art. 23; Ley 1755 de 2015 sobre peticiones de consulta, plazo de 30 días, verificar). El CNE
  es quien resuelve los escrutinios y declara elecciones en última instancia administrativa (Constitución art. 265).
  Pregunta sugerida: "En las circunscripciones de más de dos curules, ¿la lista cuya votación es exactamente igual al
  cincuenta por ciento del cuociente electoral supera el umbral del art. 263 de la Constitución para efectos de la
  asignación de curules?".
- **Registraduría Nacional, Dirección de Gestión Electoral** (autora de la CUE y de los instructivos): para pedir la
  sustentación del criterio "obtengan o superen" y si existe concepto del CNE que lo respalde.
- **Jurisprudencia a revisar (Consejo de Estado, Sección Quinta):** términos de búsqueda: "umbral" "cuociente electoral"
  "superen" "igual al umbral"; "artículo 263" "Acto Legislativo 2 de 2015" "umbral" nulidad electoral concejo;
  "umbral" "obtengan o superen". Revisar también la sentencia C-029 de 2018 de la Corte Constitucional, que según la
  nota de Función Pública declaró exequible el art. 21 del Acto Legislativo 2 de 2015, por si trata el alcance de
  "superen".
- **Documento que serviría como respuesta definitiva:** resolución o concepto del CNE que se pronuncie expresamente
  sobre la igualdad con el umbral, o sentencia de la Sección Quinta (nulidad electoral) que lo decida. Un oficio de la
  Registraduría confirma la práctica operativa pero no vincula al CNE.

### 2.6 Qué cambiar en el sistema cuando haya respuesta
Si la respuesta confirma `>=`: solo cambiar el estado a `confirmada` y reemplazar el fundamento por la cita del
documento recibido.

Si la respuesta exige `>`: crear versión de reglas nueva sin tocar el cálculo.
1. En `app/Services/Electoral/ReglasElectorales.php`, método `vigente()`, cambiar la versión (por ejemplo
   `CO-2027.01`) y la fecha de vigencia, y en la regla `umbral_general` poner `'comparacion' => '>'`, estado
   `confirmada`, fundamento con la cita del documento.
2. Para probarlo antes de fijarla: `ReglasElectorales::vigente()->conCambios('CO-2027.01', ['umbral_general' => ['comparacion' => '>']])`.
3. Casos de validación en `tests/fixtures/electoral/`: ya existe `L50-igual-al-umbral.json` (verifica `>=`; debe
   pasar a declararse con la regla alternativa y esperar `alcanza_umbral: false`, o duplicarse). Añadir
   `A1-umbral-igual-cambia-curul.json` con el ejemplo de 2.4 (entrada con las 9 listas y blanco 300) y
   `"esperado"` con `habilitadas`, `cifra_repartidora` y `curules` de la columna de la interpretación elegida, más una
   variante `...-alt.json` con `"reglas": {"version": "...", "cambios": {...}}` para la otra interpretación.
4. Ejecutar `php scripts/validar-motor-electoral.php`.

---

## 3. Supuesto B: umbral de las circunscripciones de 2 curules (30 %)

### 3.1 Pregunta jurídica
En circunscripciones donde se eligen dos miembros, ¿participan del cociente electoral las listas que superan
estrictamente el 30 % del cociente (`>`, texto literal) o también las que lo igualan (`>=`)?

### 3.2 Texto normativo

**Constitución Política, art. 263, inciso 3 (Acto Legislativo 2 de 2015, art. 21):**
> "En las circunscripciones en las que se eligen dos miembros se aplicará el sistema de cuociente electoral entre las
> listas que superen en votos el 30% de dicho cuociente. En las circunscripciones en las que se elige un miembro, la
> curul se adjudicará a la lista mayoritaria."

Estado de cotejo: **cotejado** (CUE v3 p. 247 y p. 248, y texto consolidado de Función Pública). Pendiente contra la
Secretaría del Senado.

**CUE v3, numeral 32.11.2.2.2.1, p. 250:**
> "Este umbral aplica para aquellos departamentos donde solo se eligen dos (2) curules y para las circunscripciones
> especiales de negritudes e indígenas. Para determinar el umbral, en este caso, se identifica el número total de
> votos válidos, se divide por el número de curules a proveer (2) y se multiplica el resultado por el 30 %."

Estado de cotejo: **cotejado**. La CUE no dice "obtengan o superen" para este caso; no hay texto operativo que
traslade el `>=` del umbral general. Tampoco lo hay en el Instructivo 2023 consultado.

### 3.3 Interpretaciones posibles

| Interpretación | Operador | Fundamento | Aplicada hoy |
|---|---|---|---|
| B-1 Literal | `>` | "superen en votos el 30%" (art. 263 inc. 3) | **Sí** (`umbral_dos_curules`, `>`, estado literal_pendiente_juridica) |
| B-2 Por analogía con el umbral general | `>=` | Criterio operativo "obtengan o superen" de los numerales 32.11.1.3 y 32.11.2.2.1 de la CUE, si se extiende | No |

### 3.4 Impacto práctico (calculado con el motor)

Ejemplo ilustrativo (votos hipotéticos): circunscripción de 2 curules, 100.000 votos válidos (3.000 en blanco).
Cociente 100.000/2 = 50.000; umbral = 30 % = 15.000. Votos: A 60.000; B 15.000; C 14.000; D 8.000.

| | B-1 `>` (vigente) | B-2 `>=` |
|---|---|---|
| Listas habilitadas | A | A, B |
| Curules | **A 2**, B 0 | A 1, **B 1** |

Efecto: la mitad de la corporación cambia de manos (con `>` A queda sola y se lleva las dos curules; con `>=` B entra
al reparto de residuos y gana la segunda).

Qué tan probable es: la igualdad exacta exige votos de la lista = 15 % de los válidos exactos. En la simulación fue de
aproximadamente 1 en 100.000 elecciones de 2 curules. Es un caso límite casi teórico, pero con efecto máximo.

### 3.5 ¿Existen Concejos o JAL de 2 curules?
No en las elecciones territoriales:
- **Concejos municipales:** el mínimo legal es 7 concejales (Ley 136 de 1994, art. 21; **pendiente de cotejar**).
- **Asambleas departamentales:** mínimo 11 diputados (Constitución art. 299; **pendiente de cotejar**).
- **JAL:** en Bogotá, "no menos de siete ediles" (Constitución art. 323, texto verificado en Función Pública). Para
  los demás municipios el mínimo está en la Ley 136 de 1994, arts. 119-120 (**pendiente de cotejar**; se recuerda un
  mínimo de 5, no verificado). En todo caso no hay JAL de 2 curules, y la CUE y el Instructivo descargados no
  mencionan JAL de 2 curules.
- La regla de 2 curules se aplica entonces a la **Cámara de Representantes** de los departamentos que eligen 2
  representantes, y a las circunscripciones especiales de comunidades negras e indígenas (CUE v3 p. 250). Verificar
  cuántos representantes elige hoy Arauca (se recuerda 2).

### 3.6 A quién preguntar y cómo
- **CNE, Sala Plena (consulta formal).** Pregunta: "En las circunscripciones de dos curules, ¿la lista cuya votación es
  exactamente igual al treinta por ciento del cuociente electoral participa en la distribución del art. 263 inc. 3?".
- **Registraduría, Dirección de Gestión Electoral:** para verificar si la práctica de las elecciones de Cámara 2018,
  2022 y 2026 en departamentos de 2 curules aplicó `>` o `>=` (actas E-26 CAM) y si existe instrucción interna.
- **Jurisprudencia (Sección Quinta):** términos: "dos curules" "cuociente electoral" "30%" "superen"; "circunscripción
  de dos curules" umbral Cámara de Representantes; "artículo 263" "treinta por ciento" nulidad electoral.
- **Respuesta definitiva:** concepto o resolución del CNE, o una sentencia de nulidad electoral sobre una Cámara de
  2 curules.

### 3.7 Por qué no aplica a la campaña territorial en Arauca
Ver el resumen: no hay corporaciones territoriales de 2 curules. Se documenta para completitud y para la Cámara.

### 3.8 Qué cambiar en el sistema cuando haya respuesta
Si la respuesta es `>=`: en `ReglasElectorales::vigente()` cambiar la versión y, en `umbral_dos_curules`, poner
`'comparacion' => '>='`, estado `confirmada`, fundamento con la cita.
Pruebas antes de fijar: `->conCambios('CO-2027.01', ['umbral_dos_curules' => ['comparacion' => '>=']])`.
Casos de validación: ya existen `L30-igual-al-umbral-estricto.json` (`>`) y `L30-igual-al-umbral-alt-mayor-igual.json`
(`>=`); invertir cuál es el caso base y cuál la alternativa, y añadir
`B1-dos-curules-cambia-curul.json` con el ejemplo de 3.4 (listas A 60.000, B 15.000, C 14.000, D 8.000, blanco 3.000).

---

## 4. Supuesto C: curul del segundo en Alcaldía y Gobernación

### 4.1 Pregunta jurídica
Cuando el candidato que sigue en votos al alcalde o gobernador acepta la curul en el Concejo o la Asamblea, ¿el
cociente electoral y el umbral (50 %) se calculan con el total de curules N de la corporación o con las restantes N-1?

(La cifra repartidora se aplica en todo caso sobre N-1 curules, que son las que quedan por repartir. La duda es solo
la base del cociente y del umbral.)

### 4.2 Texto normativo

**Constitución Política, art. 112, incisos adicionados por el art. 1 del Acto Legislativo 2 de 2015**
(texto consolidado de Función Pública):
> "El candidato que le siga en votos a quien la autoridad electoral declare elegido en el cargo de Presidente y
> Vicepresidente de la República, Gobernador de Departamento, Alcalde Distrital y Alcalde municipal tendrá el derecho
> personal a ocupar una curul en el Senado, Cámara de Representantes, Asamblea Departamental, Concejo Distrital y
> Concejo Municipal, respectivamente, durante el periodo de la correspondiente corporación."
>
> "(...) Las demás curules no aumentarán el número de miembros de dichas corporaciones."
>
> "En caso de no aceptación de la curul en las corporaciones públicas de las entidades territoriales, la misma se
> asignará de acuerdo con la regla general de asignación de curules prevista en el artículo 263."

Estado de cotejo: **cotejado** contra Función Pública; **pendiente** contra la Secretaría del Senado.

**Ley 1909 de 2018 (Estatuto de la Oposición), art. 25:** el texto literal **no se pudo obtener**; **pendiente de
cotejar**. La CUE y el Instructivo la citan como desarrollo de las reglas anteriores (ver abajo).

**Resolución 2276 del 11 de junio de 2019 del CNE:** texto literal **no obtenido**; **pendiente de cotejar**. Solo se
conoce lo que reproducen la CUE y el Instructivo (art. 2 de la resolución: manifestación escrita en 24 horas).

**CUE v3, numeral 32.11.3, pp. 250-251:**
> "En aplicación de la Ley Estatutaria 1909 de 2018 y la Resolución 2276 del 11 de junio de 2019 del Consejo Nacional
> Electoral, los candidatos que sigan en votos a quienes la autoridad electoral declare elegidos en los cargos de
> gobernador, alcalde distrital y alcalde municipal tendrán derecho personal a ocupar, en su orden, una curul en las
> Asambleas Departamentales, Concejos Distritales y Concejos Municipales respectivos, durante el periodo de estas
> corporaciones (...)"
>
> "(...) dentro de las veinticuatro (24) horas siguientes a la declaratoria de la elección (...) los candidatos que
> ocuparon el segundo (2°) puesto en votación deberán manifestar, por escrito, por una sola vez y sin posibilidad de
> retracto, su decisión de aceptar o no una curul (...)" 
>
> "Si vencido el plazo señalado, el candidato que siga en votos (...) no presenta manifestación escrita de asentimiento o
> no de la curul en la corporación pública, se entenderá que no acepta y se dejará constancia en el acta de escrutinio."
>
> "En caso de que el voto en blanco o promotores de este obtengan la segunda votación en las elecciones de cargos
> uninominales, no será tenida en cuenta (...)"

El Instructivo de escrutinios 2023, numeral 3.7, pp. 36-37, reproduce lo mismo. Estado de cotejo: **cotejado**.

**CUE v3, numeral 32.11.1.2, p. 248 (definición del cociente):**
> "Para calcular el cuociente electoral se divide el total de votos válidos por el número de curules a proveer por
> corporación."

Estado de cotejo: **cotejado**. Observación: "curules a proveer por corporación" es ambiguo. Puede leerse como el total
de curules de la corporación (N) o como las que quedan por proveer una vez descontada la del segundo (N-1). Ni la CUE
ni el Instructivo consultados dicen cuál es la base cuando el segundo acepta. La búsqueda de "112", "segunda votación"
y "1909" en la CUE no arroja ningún procedimiento numérico adicional: solo describe la aceptación y la declaratoria,
no el cálculo.

El texto de la guía de la MOE (Sistema Electoral: Elecciones Autoridades Locales, sexta edición) dedica una sección al
art. 112 y al art. 25 del Estatuto de la Oposición (aprox. p. 40 del documento), pero esa sección es gráfica y no se
pudo leer en texto; **pendiente de revisión manual**. La guía MOE no es fuente normativa.

### 4.3 Interpretaciones posibles

| Interpretación | Cociente y umbral | Cifra repartidora | Fundamento | Aplicada hoy |
|---|---|---|---|---|
| C-1 Restantes | V/(N-1); umbral 50 % de ese cociente | N-1 | Las "demás curules no aumentarán el número de miembros": la del segundo ocupa una de las N, por lo que solo N-1 se reparten por la regla general | **Sí** (`curul_segundo_base`, `restantes`, estado supuesto) |
| C-2 Total | V/N; umbral 50 % de ese cociente | N-1 | "Cuociente = votos válidos / curules a proveer por corporación", leyendo N como las de la corporación | No |
| C-3 (a verificar en la Resolución 2276) | Distinta: la curul del segundo se asigna después de repartir N por la regla general y se descuenta de alguna lista | | No hay texto consultado que la respalde; se incluye como pregunta abierta | No |

### 4.4 Impacto práctico (calculado con el motor)

Ejemplo con el tamaño de la Asamblea de Arauca (11 diputados), votos hipotéticos: 14 listas, 33.000 votos válidos
(380 en blanco). El segundo candidato del Gobernador acepta la curul; se reparten 10.
Votos: B 1.620; L0 3.100; L1 3.050; L2 2.900; L3 2.800; L4 2.350; L5 1.400; L6 1.600; L7 2.950; L8 2.200; L9 1.350;
L10 3.150; L11 1.550; L12 2.600.

| | C-1 restantes (N-1 = 10, vigente) | C-2 total (N = 11) |
|---|---|---|
| Cociente | 33.000/10 = 3.300 | 33.000/11 = 3.000 |
| Umbral (50 %) | 1.650 | 1.500 |
| Lista B (1.620 votos) | **no habilitada** | habilitada |
| Cifra repartidora | 1.575 | 1.620 |
| Curules | L10 **2**, B 0 | L10 **1**, B **1** |
| Resto de listas | L0, L1, L2, L3, L4, L7, L8, L12: 1 cada una | igual |

Efecto: una curul pasa entre la lista B y la lista L10 solo por la base del umbral.

Qué tan probable es (simulaciones sintéticas, no datos reales):
- La base cambia **qué listas quedan habilitadas** en una proporción alta: 9 % de los escenarios de 15 curules y 15 %
  de 11 curules (con 5 a 12 listas), y 27 % de 7 curules.
- La base cambia **las curules** en pocos casos si se toman elecciones aleatorias: 0 de 6.000 escenarios para 15 y 11
  curules con hasta 12 listas, y 0,4 % para 7 curules.
- Si se fuerza que una lista quede dentro de la franja de duda, el cambio de curules depende de la fragmentación: en 11
  curules, 0,3 % con 13 listas y 1,7 % con 14 listas (además de la lista de la franja); en 15 curules no se encontró
  ningún caso con hasta 14 listas, y con 8 a 22 listas hubo cambio en 1,1 % (88 de 8.000). El ejemplo de arriba es de ese
  tipo: una Asamblea con muchas listas y una de ellas justo en la franja.
- A diferencia de A y B, **no depende de un empate exacto**: basta que una lista quede entre V/(2N) y V/(2(N-1)) de los
  votos, y que esa lista tenga votos suficientes para alcanzar la cifra repartidora. En un Concejo de 15 la franja es de
  3,33 % a 3,57 % de los válidos.
- Aplica cada vez que el segundo candidato acepta la curul, lo cual es frecuente. Por eso su prioridad es alta.

### 4.5 A quién preguntar y cómo
- **Consulta formal al CNE** (Sala Plena), que expidió la Resolución 2276 de 2019. Pregunta sugerida: "Cuando el
  candidato que sigue en votos al alcalde o gobernador acepta la curul del art. 112 de la Constitución, ¿para hallar el
  cuociente electoral y el umbral del art. 263 se toma como divisor el número total de curules de la corporación o el
  número de curules restantes después de descontar la del segundo? ¿Y la cifra repartidora?". Pedir además copia del
  procedimiento aplicado por el CNE en el escrutinio general de la declaratoria de Asambleas y Concejos de 2023.
- **Registraduría, Dirección de Gestión Electoral:** pedir el formulario o el aplicativo (E-26 de Concejo/Asamblea)
  que se usó en las elecciones de 2023 con segundo aceptante y cómo calculó el cociente. Como evidencia
  directa de la práctica, solicitar copia de las actas de escrutinio de 2023 de cualquier Concejo o de la Asamblea de
  Arauca donde el segundo haya aceptado la curul, si existió el caso.
- **Jurisprudencia (Sección Quinta):** términos de búsqueda: "artículo 112" "curul" "segundo" "cuociente electoral";
  "Resolución 2276 de 2019" nulidad; "Estatuto de la Oposición" "artículo 25" curul candidato que sigue en votos;
  "curul del segundo" "umbral" "concejo"; "derecho personal a ocupar una curul" cifra repartidora. Revisar también el
  control de constitucionalidad de la Ley 1909 de 2018 (Corte Constitucional, sentencia C-018 de 2018, **pendiente de
  verificar** el número y su alcance sobre el art. 25).
- **Respuesta definitiva:** una resolución o concepto del CNE que indique el divisor, o la propia Resolución 2276 de
  2019 si lo trata (verificar su texto completo), o una sentencia de la Sección Quinta sobre un Concejo o Asamblea con
  curul del segundo.

### 4.6 Qué cambiar en el sistema cuando haya respuesta
- Si la respuesta es "total": en `ReglasElectorales::vigente()` cambiar versión y fecha y poner
  `'curul_segundo_base' => 'total'`, estado `confirmada`, fundamento con la cita. Antes: `->conCambios('CO-2027.01', ['curul_segundo_base' => 'total'])`.
- Si es "restantes": solo cambiar estado a `confirmada` y el fundamento.
- Si la respuesta es la hipótesis C-3 (procedimiento distinto), **no basta con cambiar una regla**: requiere definir
  el procedimiento y modificar la capa de cálculo; se vuelve a escalar.
- Casos de validación: ya existen `S112-base-restantes.json` y `S112-base-total.json` (7 curules). Añadir
  `C1-asamblea-11-base.json` con el ejemplo de 4.4 y `esperado` (habilitadas, umbral 1650 o 1500, cifra 1575 o 1620,
  curules) para la interpretación elegida, y la otra como variante con `"reglas"`. Idealmente, añadir un caso
  `"tipo": "oficial"` con el acta E-26 real de una corporación de 2023 en que el segundo aceptó.

---

## 5. Supuesto D: Alcaldía de Bogotá (art. 323)

### 5.1 Preguntas jurídicas
1. ¿La base del 40 % y de los 10 puntos son los votos válidos (con el voto en blanco), los votos por candidatos
   (sin blanco) o los votos depositados (incluidos nulos y no marcados)?
2. ¿Se gana con "40 % o más" (`>=`) o con "más del 40 %" (`>`)?
3. ¿La diferencia con el segundo debe ser "10 puntos o más" (`>=`) o "más de 10 puntos" (`>`)?

### 5.2 Texto normativo

**Constitución Política, art. 323 (modificado por el art. 1 del Acto Legislativo 3 de 2019)**, texto consolidado de
Función Pública (gestor normativo):
> "El Alcalde Mayor será elegido para un período de cuatro años, por el 40 por ciento de los votos que, de manera
> secreta y directa, depositen los ciudadanos con las formalidades que determine la ley, siempre que sobrepase al
> segundo candidato más votado por 10 puntos porcentuales. Si ningún candidato obtiene dicha mayoría, se celebrará una
> nueva votación que tendrá lugar tres semanas más tarde, en la que solo participarán los dos candidatos que hubieren
> obtenido las más altas votaciones. Será declarado Alcalde Mayor quien obtenga el mayor número de votos, en la
> segunda vuelta."

Estado de cotejo: **cotejado** contra Función Pública (fuente oficial secundaria). **Pendiente** contra la Secretaría
del Senado (<https://www.secretariasenado.gov.co/senado/basedoc/constitucion_politica_1991_pr010.html#323>, enlace a
verificar; el sitio no estuvo accesible) y contra el Diario Oficial del Acto Legislativo 3 de 2019.

Además, la guía de la MOE (Sistema Electoral: Elecciones Autoridades Locales, p. 18) lo parafrasea así: "(...) debe
ser elegida por el 40 por ciento de los votos, sobrepasando al segundo candidato más votado por 10 puntos
porcentuales". Es una paráfrasis, no norma. **Cotejado** (texto leído).

La CUE v3 y el Instructivo 2023 **no desarrollan** esta regla: el numeral 32.11.2.1 de la CUE (p. 250) solo dice que
en los cargos uninominales "la comisión escrutadora declarará elegido al candidato con la mayor votación". No hay
instrucción operativa de la Registraduría sobre la base ni sobre los operadores.

Observaciones textuales para los abogados:
- "Por el 40 por ciento de los votos que (...) depositen los ciudadanos": la norma habla de votos "depositados", no de
  "votos válidos". La noción de "votos válidos" proviene de otros textos (Código Electoral art. 137 y art. 258 par. 1
  de la Constitución, que usa "total de votos válidos" para el voto en blanco mayoritario).
- "Por el 40 por ciento": no dice "más del 40" ni "al menos el 40". Contrasta con el art. 258 par. 1, que sí usa
  "mayoría" del total de votos válidos para el blanco.
- "Siempre que sobrepase al segundo (...) por 10 puntos porcentuales": se puede leer como superar al segundo en 10 puntos
  o más, o en más de 10.

### 5.3 Interpretaciones posibles

| Punto | Interpretación | Aplicada hoy |
|---|---|---|
| Base | D-1 Votos válidos (listas o candidatos más blanco; sin nulos ni no marcados) | **Sí** (`bogota.base = validos`) |
| Base | D-2 Votos por candidatos (sin blanco) | No |
| Base | D-3 Votos depositados (válidos más nulos y no marcados), según la letra "depositen" | No |
| 40 % | D-4 `>=` (alcanzar el 40 %) | **Sí** |
| 40 % | D-5 `>` (superar el 40 %) | No |
| 10 puntos | D-6 `>=` (diferencia de 10 puntos o más) | **Sí** |
| 10 puntos | D-7 `>` (diferencia mayor a 10 puntos) | No |

El estado de la regla `bogota` es **supuesto**.

### 5.4 Impacto práctico (calculado con el motor y a mano)

**Caso 1: límites exactos** (votos hipotéticos a escala de Bogotá). Válidos 3.900.000 (blanco 780.000); a 1.560.000
(40,00 %); b 1.170.000 (30,00 %); c 390.000. Diferencia exacta 10,00 puntos.
- Reglas vigentes (`>=`, `>=`): **gana a en primera vuelta**.
- Con `>` en el 40 %, o con `>` en los 10 puntos, o con ambos: **segunda vuelta entre a y b**.
Probabilidad: coincidir exactamente en el límite con millones de votos es de menos de 1 en 100.000 por cada límite, y
menos todavía que coincidan ambos. El operador casi no importa en la práctica.

**Caso 2: la base** (votos hipotéticos). Válidos 3.900.000 (blanco 234.000 = 6 %); nulos 60.000; no marcados 40.000;
a 1.520.000; b 1.050.000; c 600.000; d 496.000.

| Base | Votos de la base | a | Diferencia a-b | Resultado |
|---|---|---|---|---|
| D-1 Válidos con blanco (vigente, calculado con el motor) | 3.900.000 | 38,97 % | 12,05 puntos | **Segunda vuelta a y b** |
| D-2 Solo candidatos (cálculo a mano) | 3.666.000 | 41,46 % | 12,82 puntos | **a gana en primera vuelta** |
| D-3 Depositados (cálculo a mano) | 4.000.000 | 38,00 % | 13,00 puntos | Segunda vuelta |

Efecto: la base decide si hay segunda vuelta. Ocurre siempre que el líder quede entre 40 x (1 - b) % y 40 %, donde b es
la proporción del voto en blanco. Con 6 % de blanco, entre 37,6 % y 40 % de los válidos. En una elección fragmentada
ese rango no es despreciable. **Es la parte de mayor riesgo del supuesto D.**

Aviso técnico: hoy el motor solo soporta la base `validos` en Bogotá (si la regla trae otra base, falla con error).
Cambiar a D-2 o D-3 exige una modificación pequeña del cálculo (ver 5.6), no solo un cambio de regla.

### 5.5 A quién preguntar y cómo
- **CNE** (consulta formal; verificar qué autoridad declaró la elección del Alcalde Mayor en 2023, que es quien aplicó la base). Preguntas: base de cálculo del 40 %
  y de la diferencia de 10 puntos; si basta igualar. Pedir el acta de declaratoria de 2023 y el procedimiento aplicado.
- **Registraduría, Dirección de Gestión Electoral:** si hay instrucción para el aplicativo de escrutinios sobre el
  cálculo del 40 % (formulario E-26 ALC Bogotá) y cuál es la base.
- **Ley:** revisar si alguna ley estatutaria o reglamentaria posterior al Acto Legislativo 3 de 2019 desarrolló el
  cálculo (búsqueda: "Acto Legislativo 03 de 2019" "Alcalde Mayor" "segunda vuelta" reglamentación).
- **Jurisprudencia:** Corte Constitucional (revisión del Acto Legislativo 3 de 2019; término: "Acto Legislativo 03 de
  2019" demanda "segunda vuelta" Bogotá) y Sección Quinta del Consejo de Estado (términos: "Alcalde Mayor de Bogotá"
  "40 por ciento" "diez puntos porcentuales" "votos válidos"; "artículo 323" "segunda vuelta" nulidad electoral).
- **Respuesta definitiva:** resolución del CNE, o sentencia de la Sección Quinta, o la propia declaratoria del CNE de
  2023 si aplicó una base explícita.

### 5.6 Qué cambiar en el sistema cuando haya respuesta
- **Solo operadores** (D-4/D-5, D-6/D-7): crear versión nueva sin tocar el cálculo:
  `->conCambios('CO-2027.01', ['bogota' => ['comparacion_pct' => '>', 'comparacion_ventaja' => '>']])` (ajustar cada
  operador según la respuesta); luego editar `vigente()` con versión, fecha, estado `confirmada` y fundamento.
- **Base distinta de votos válidos:** hoy `ResultadoUninominal` lanza excepción si `bogota.base` no es `validos`. Habrá
  que habilitar en el cálculo la base `candidatos` o `depositados` (cambio pequeño en la capa 2) y luego poner el valor
  en la regla. Se solicita al equipo de desarrollo como tarea explícita; no está resuelto por solo cambiar reglas.
- Casos de validación: ya existen `U3-bogota-limites-exactos.json` (`>=`) y `U3b-bogota-limites-alt-estricto.json`
  (`>`). Añadir `D1-bogota-base-blanco.json` con el Caso 2 (listas a, b, c, d; blanco 234.000; nulos 60.000; no
  marcados 40.000) con resultado esperado según la base elegida, y el caso oficial del E-26 de Bogotá 2023 si se
  obtiene.

---

## 6. Puntos ya resueltos (para que conste)

1. **Redondeo.** El motor no aplica redondeo intermedio: cociente, umbral y cifra repartidora se manejan con aritmética
   entera y fraccionaria exacta; el redondeo solo es de presentación. Regla `precision`, estado `confirmada`. Criterio
   técnico: la CUE no establece redondeo en la comparación con el umbral ni en la cifra repartidora (los ejemplos de
   los instructivos trabajan con cifras enteras). Los ejemplos de este documento usan la misma aritmética exacta.
2. **Doble marca en la misma lista.** Cuando el elector marca dos o más candidatos de una misma lista sin marcar el logo,
   el voto no va para ningún candidato pero sí para la lista. Regla `doble_marca_misma_lista`, estado `confirmada`.
   **Cotejado**: CUE v3, numeral 24.1.1, p. 164:
   > "Cuando el elector marca dos o más candidatos de una misma lista, sin marcar el logo del partido, movimiento
   > político o grupo significativo de ciudadanos. En este caso el voto no va para ningún candidato, pero sí para el
   > partido, movimiento político o grupo significativo de ciudadanos."

---

## 7. Registro de cotejo de las citas

| Cita | Documento y ubicación | Estado |
|---|---|---|
| Art. 263 C.P. (umbral, cifra repartidora, 30 %) | CUE v3 pp. 246-248; Función Pública | **Cotejado**; falta Secretaría del Senado |
| "Obtengan o superen" / "no supere" | CUE v3 pp. 248-249; Instructivo 2023 pp. 33-34 | **Cotejado** |
| Umbral de 2 curules, CUE 32.11.2.2.2.1 | CUE v3 p. 250 | **Cotejado** |
| Definición de cuociente, CUE 32.11.1.2 | CUE v3 p. 248 | **Cotejado** |
| Art. 112 C.P. (incisos del segundo) | Función Pública | **Cotejado** con fuente secundaria oficial; falta Secretaría del Senado |
| CUE 32.11.3 y Instructivo 3.7 (aceptación de la curul) | CUE v3 pp. 250-251; Instructivo pp. 36-37 | **Cotejado** |
| Ley 1909 de 2018, art. 25 (texto literal) | No obtenido | **Pendiente de cotejar** |
| Resolución CNE 2276 de 2019 (texto literal) | No obtenido; solo referencias de CUE e Instructivo | **Pendiente de cotejar** |
| Art. 323 C.P. (Bogotá) | Función Pública (con nota de modificación por AL 3 de 2019) | **Cotejado** con fuente secundaria oficial; falta Secretaría del Senado y Diario Oficial |
| Paráfrasis MOE del art. 323 | Guía MOE Autoridades Locales, p. 18 | **Cotejado** (no normativo) |
| Doble marca, CUE 24.1.1 | CUE v3 p. 164 | **Cotejado** |
| Mínimos de curules (Ley 136 de 1994 art. 21; Const. art. 299; JAL) | No verificados en los documentos oficiales | **Pendiente de cotejar** |
| Art. 258 par. 1 C.P. (blanco, votos válidos) | CUE v3, numeral 1.2.1.2 | **Cotejado** |
| Ley 1755 de 2015 (plazo de consultas, 30 días); art. 265 C.P. (competencias CNE) | Recordado, no verificado | **Pendiente de cotejar** |
| Sentencia C-029 de 2018 (exequibilidad del art. 21 AL 2/2015) | Nota de Función Pública | Referencia cotejada; contenido no leído |
| Sentencia C-018 de 2018 (Ley 1909) | Recordada, no verificada | **Pendiente de cotejar** |

Documentos de referencia: Circular Única Electoral versión 3 (Registraduría Nacional, 13 de octubre de 2023);
Instructivo de escrutinios 2023 (Registraduría); texto consolidado de la Constitución, Función Pública
(funcionpublica.gov.co, gestor normativo); guía MOE "Sistema Electoral: Elecciones Autoridades Locales", sexta edición.
Las páginas citadas corresponden a la numeración impresa de esos documentos; confirmarlas contra la edición vigente.

Nota sobre los ejemplos: todos los votos de los ejemplos son **hipotéticos** (el tamaño de las corporaciones, 15 curules
para el Concejo de Arauca y 11 diputados para la Asamblea, sí es el real en los ejemplos que lo indican). Los cálculos se
ejecutaron con `RepartoCurules` y `ResultadoUninominal` en su versión de reglas `CO-2026.12` y con versiones alternas
construidas con `ReglasElectorales::conCambios`. Los porcentajes de probabilidad vienen de simulaciones con
distribuciones sintéticas de votos y sirven como orden de magnitud, no como pronóstico.
