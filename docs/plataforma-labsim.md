# Plataforma LabSim — estado al 2026-12-01

Documento de traspaso: dónde está cada cosa, qué se decidió y qué falta. Sirve para seguir trabajando desde otra sesión (por ejemplo, Claude Code en la web) sin la memoria local de este PC.

## Qué es LabSim ahora

**LabSim es el proyecto completo: "laboratorios de simulación"**, no solo una app. Tiene dos productos con backend y dos herramientas en el navegador:

- **LabSim ORL**, el simulador clínico (audiología, electrofisiología, rinología y sueño; incluye OSCE). Es la app de escritorio. "LabSim ORL" es el **nombre provisorio** decidido el 2026-12-01; sigue pendiente un nombre propio (ver abajo).
- **FisioAccess**: el laboratorio de fisiología (ECG, EMG, espirometría y presión arterial). App de Vanessa Uribe.
- **Labyrinthus 3D** (`Debaq/labyrinthus3d`, publicado en https://tecmedhub.org/labyrinthus3d/): el oído interno en 3D (módulos Vestibular, Auditivo, Postural y Electrodos). En el navegador, sin backend.
- **trainHIT** (`Debaq/trainhit`, publicado en https://tecmedhub.org/trainhit/): vHIT didáctico con la webcam, con pacientes simulados. En el navegador, sin backend; tope de 30 fps para que no se use con pacientes.
- **Un solo backend, que se llama LabSim**, para los dos productos: mismos cursos, docentes, estudiantes, ingreso por código, vínculo con Moodle y un historial común del estudiante. Se venden por separado con **licencias por institución y producto**. La API se mantiene limpia (todo en JSON por `api/*.php`) para poder migrar a Node algún día sin tocar las apps.

## Repositorios (todos en la cuenta Debaq, salvo FisioAccess)

| Repo | Visibilidad | Qué tiene |
|---|---|---|
| `Debaq/LabSim` | público | La app ORL (PySide6), el libro de casos, `docs/manual/` (manuales del estudiante y del docente, con sus scripts de captura). Releases y CI (workflows manuales). |
| `Debaq/labsim-backend` | **privado** | El backend (PHP 7.4 + SQLite): API, panel docente, portal del estudiante, LTI, OSCE, informes. Viene de `labsim_backend/` con su historia (512 commits). |
| `Debaq/labsim-web` | público | El sitio (`sitio/`), el folleto (`folleto/`) y `hacer_manual_web.py` (arma los manuales web desde `../LabSim/docs/manual` o `LABSIM_REPO`). |
| `Vanne11/FisioAccess` | público, de Vanessa (Debaq tiene escritura) | App de escritorio Tauri 2 (Rust) + React/TypeScript + firmware. **Se trabaja en rama con PR para ella**, nunca directo a main. |

En el PC de Nicolás viven como carpetas vecinas en `~/Escritorio/Proyectos/`: `LabSim`, `labsim-backend`, `labsim-web`, `FisioAccess`. Los scripts de la app que usan el backend lo buscan en `../labsim-backend` o en la variable `LABSIM_BACKEND` (`docs/manual/capturas/capturar_portal.sh`, `capturar_docente.sh`, `scripts/nasal/cuadros_backend.py`).

## Dónde está publicado

- **Sitio**: https://labsim.tecmedhub.org. La raíz es la portada de LabSim con los cuatro laboratorios (Labyrinthus 3D y trainHIT enlazan a tecmedhub.org). LabSim ORL vive en `/orl/` con `orl/conoce/` y `orl/manual/`; `/conoce/` y `/manual/` solo redirigen ahí. FisioAccess en `/fisioaccess/`. Las tarjetas de vista previa al compartir (`img/og-*.jpg`) salen de `og/tarjeta.html` con `hacer_og.sh`. Está en la misma cuenta cPanel que tmeduca (`/home/tmeducao/labsim.tecmedhub.org`). No pisar el `.htaccess`, `.user.ini` ni `php.ini` que puso cPanel en esa raíz.
- **Backend**: sigue en https://tmeduca.org/labsim/backend/ para no romper la app. Panel docente: https://tmeduca.org/labsim/backend/public/admin/login.php (el botón "Ingresar" del sitio lleva ahí).
- `tmeduca.org/labsim/` redirige (301, `labsim/.htaccess`) a labsim.tecmedhub.org, **excepto** `labsim/backend/`.
- La vista previa vieja `tmeduca.org/labsim/nuevo/` se borró. El portal JSON viejo de FisioAccess (`tmeduca.org/fisioaccess/`) se retiró del hosting (exponía sus `data/*.json`).

## Cómo se publica

Por un **túnel de archivos firmado** (PHP en la raíz del sitio + cliente `tunel.py`). Las claves privadas están **solo en el PC de Nicolás** (`~/.config/tunel/`), así que desde la web no se puede publicar: se deja el cambio en el repo y se publica desde el PC.

- Sitio: `tunel.py --sitio labsim sync --si` y luego `diff` (debe decir "Igual"). Vence 2026-12-31.
- Backend (tmeduca): `tunel.py subir <archivo> labsim/backend/...` (hace lint PHP 7.4 y guarda respaldo en `.tunel/respaldo/`). Vence 2026-12-15.
- El hosting es **PHP 7.4**: nada de `match`, `str_contains`, enums, etc. en el backend.

## Reglas del sitio y de las páginas de producto (decididas por Nicolás)

- Las páginas de producto siguen la lectura de la portada de LabSim: antetítulo + frase grande, bajada corta, beneficios, capturas, cifras simples, recorrido por pasos, imágenes que se abren grandes al pinchar.
- **Nada de personas/equipo, dinero (costos, precios, comparaciones en USD) ni detalles técnicos** (chips, conexiones, pulgadas) en las páginas de producto.
- **Nunca "código abierto"**, licencias ni enlaces al repo en el sitio, el folleto o los manuales ("la universidad me los cortaría"). Las descargas sí apuntan a los instaladores de GitHub Releases.
- Textos literales, sin metáforas con doble sentido en Chile (se rechazó "Con las manos en las perillas" y "El box clínico, en cada computador").
- El OSCE es una sección, no la portada.
- Créditos obligatorios: UACh (lugar de nacimiento y primer cliente) y **ANID**: logo Minciencia–ANID y la mención "Financiado por la Agencia Nacional de Investigación y Desarrollo, ANID / Concurso Valorización de la Investigación en la Universidad, VIU 2026 (VIU26P0185)" (etapa FisioAccess). Van en la sección Origen, el pie del sitio, Conoce más, FisioAccess y el folleto.
- Contacto por WhatsApp: +56 9 7992 9146 (`const WHATSAPP = "56979929146"` en `sitio/index.html` y `sitio/orl/index.html`; el folleto se imprime con `folleto.html?wa=...`).
- El proyecto FisioAccess VIU ya está adjudicado: la postulación es solo fuente de información, no se revisa.

## Pendiente

1. **Nombre propio del simulador ORL.** Debe funcionar en el mercado anglosajón y ser registrable en INAPI (no una palabra común). No proponer partes del oído ni palabras sueltas del español. Pensar en marketing: es un centro clínico ORL simulado completo. Mientras tanto se usa "LabSim ORL" (ruta `/orl/` del sitio); al cambiarlo, reemplazar el texto en `labsim-web` y mover `sitio/orl/`.
2. **FisioAccess dentro de LabSim** (plan aprobado en lo general):
   - Backend: licencias por institución y producto; actividades de FisioAccess dentro de los cursos; API para la app (ingreso del estudiante, lista de actividades, subir registro PDF + datos crudos comprimidos); sección FisioAccess en el panel docente (actividades, entregas, revisión con nota y comentario); registros en el portal del estudiante.
   - App de Vanessa (solo la conexión, no el diseño): ingreso con el código del curso y modo sin cuenta; botón "Entregar" junto a "Guardar PDF"; **señal en los celulares**: terminar el servidor WebSocket de `crates/fisio-http` (hoy es un esqueleto con TODO), que la app sirva una página liviana en la red del laboratorio y muestre un QR. La señal en vivo no pasa por el hosting.
   - Hoy la app no tiene login ni sube nada: solo guarda el PDF en el computador.
3. **PWA de "LabSim completo"**: gancho y a la vez parte de la plataforma. Alcance por definir (qué incluye y en qué repo vive).
4. **Portal JSON viejo de FisioAccess**: copia completa solo en el PC (`~/Escritorio/Proyectos/fisioaccess-portal`, con datos reales en `data/`, fuera de git). Tiene dos arreglos y un `tema.css` con la paleta de LabSim. Queda como referencia; el plan es rehacer sus funciones en el backend de LabSim.
5. **Nunca subir al hosting** `docs/manual/capturas/fake_login_admin.php` ni `fake_lti_docente.php` (abren sesión sin contraseña; solo para capturas locales).
6. Detalles de la app ORL vistos al hacer los manuales y no corregidos: barra horizontal en la tabla de práctica libre; ejes repetidos y símbolos raros en el gráfico latencia-intensidad; "cita eliminada" en fichas sin cita; "(sin nombre informado)" en Vínculos; "Probar conexión" solo en la pantalla de usuario y contraseña; selector Z de un caso NR que mostró "A"; los cursores A/A' salen en las curvas del informe ABR.
7. Detalle de la app FisioAccess: textos sin tilde ni eñe ("Senal ECG", "Calibracion", "Configuracion", "Grabacion").
8. **Folleto**: su QR apunta a la raíz del sitio, que ahora es la portada general. En la próxima impresión, apuntarlo a `labsim.tecmedhub.org/orl/`.
9. **Labyrinthus 3D y trainHIT** no enlazan de vuelta a LabSim; su `tarjeta.png`/`og` puede estar desactualizado (el de Labyrinthus muestra una versión vieja).
10. **AudioPAC** (procesamiento auditivo central, `Debaq/audiopac`): por decidir si entra como laboratorio en la portada.
