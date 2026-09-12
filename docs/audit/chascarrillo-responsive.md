# Auditoría visual y dinámica responsive de Chascarrillo

Fecha: 2026-09-03 (Europe/Madrid)

## Conclusiones y plan mínimo de intervención

Chascarrillo no está todavía correctamente operativo en móvil con el tema de referencia **Default (System)**. El bloqueo principal no es cosmético: la pantalla de autenticación Default no renderiza el formulario y muestra en su lugar una referencia de componente Blade sin resolver. Sin autenticación no puede utilizarse la administración. En Cyberpunk, una sesión administrativa ya existente permite llegar a los CRUD, pero sus tablas de posts, páginas, menús y etiquetas tienen anchuras intrínsecas muy superiores al área útil móvil y las acciones quedan fuera de la primera vista.

La portada, el listado del blog, un artículo real y una página estática se adaptan sin desbordamiento horizontal global a 360, 390 y 768 px en ambos temas. Default presenta además un desbordamiento de navegación de 15 px a 1024 px. No se observaron imágenes deformadas en esas rutas.

Orden mínimo propuesto, aplicando la navaja de Ockham:

1. Corregir en **Alxarafe** la resolución/renderizado del componente usado por el login Default y validar autenticación a 360–1440 px. Es el único bloqueo total.
2. Corregir una sola vez el patrón compartido de navegación en **Chascarrillo** para que pueda contraerse o envolver sin recortar herramientas, incluida la franja problemática de 1024 px.
3. Aplicar un patrón común de tabla móvil (contenedor desplazable con affordance visible y acciones alcanzables) en el nivel propietario: plantillas Chascarrillo para posts/páginas/menús y renderer compartido Alxarafe/resource-controller para recursos genéricos como etiquetas.
4. Tras recuperar el login Default, repetir únicamente la prueba de interacción de Select2, pestañas y modales en Default; Cyberpunk ya carga Select2 sin desbordamiento cerrado. No ampliar componentes ni crear excepciones por tema salvo evidencia nueva.

## Alcance, entorno y método

Auditoría sin cambios de código ni de `vendor/`. Se ejecutó la composición Docker existente en `http://127.0.0.1:8082` (nginx, PHP y MariaDB ya estaban activos), con Chrome 152 headless. Se capturó el viewport visible a 360, 390, 768, 1024 y 1440 px y se midieron `innerWidth`, `documentElement.scrollWidth`, elementos fuera del viewport, tablas, Select2 y modales presentes.

Se compararon exclusivamente **Default (System)** y **Cyberpunk**, según la indicación posterior. Las capturas PNG están en [`docs/audit/evidence`](evidence/). `metrics.json` contiene la última pasada automatizada (Default); las capturas sin prefijo corresponden a Cyberpunk y las prefijadas `default-` a Default. Las capturas `*-article-*` iniciales documentan una ruta inexistente y no se usan como evidencia; las válidas son `default-article-real-*`.

La barra PHP DebugBar aparece porque `security.debug=1`; puede reducir el área visible y no debe confundirse con UI de producción.

## Temas y entradas frontend

Tema configurado en la demo local: **cyberpunk** (`config.json`, `main.theme`). El selector guarda una preferencia temporal en sesión; para la comparación se seleccionó Default sin modificar código. Producción documentada por el repositorio: `https://alxarafe.com`; el 2026-09-03 carga CSS `/themes/cyberpunk/css/default.css`, por lo que su tema activo observable es **Cyberpunk**, pero toda petición termina en `Admin.Error` por el controlador inexistente `FrameworkTest::Test`. Por ello no fue posible validar rutas representativas de producción; este informe no extiende ese fallo a una auditoría de Alxarafe.

Inventario:

- Punto de entrada HTTP: `public_html/index.php`; rutas amigables: `routes.php`.
- Layout y parciales de aplicación: `templates/layout/clean.blade.php`, `templates/partial/{head,footer,project_menu,user_menu,theme_switcher}.blade.php`.
- Plantillas públicas: `Modules/Chascarrillo/Templates/blog/*`, `Modules/Chascarrillo/Templates/page/chascarrillo/*` y `templates/page/show.blade.php`.
- Plantillas administrativas propias: `templates/{post,page_admin,menu,media,page,form}/*` y `Modules/Chascarrillo/Templates/post/sync.blade.php`.
- Renderer administrativo compartido: `vendor/alxarafe/alxarafe/templates/{resource,core,component,partial}/*`.
- Componentes dinámicos de resource-controller: `/public_html/js/resource.bundle.js`, publicado desde `vendor/alxarafe/resource-controller/public/js/resource.bundle.js`; las descripciones se integran mediante `AlxarafeResourceBridgeTrait`.
- CSS base: `/public_html/alxarafe/assets/css/alxarafe-content.css` y `alxarafe.min.css`.
- Temas publicados: `public_html/themes/{default,alternative,cyberpunk,high-contrast,vintage}`; existe además `chascarrillo`. Los orígenes instalados están en `vendor/alxarafe/alxarafe/templates/themes/*`; `scripts/publish_theme_assets.php` copia primero framework y después overrides de `templates/themes/*`.
- Override específico presente: `templates/themes/cyberpunk/*` y `public_html/themes/cyberpunk/*`. Default no tiene plantilla especial de aplicación, solo CSS publicado.
- Dependencias frontend externas observadas: Bootstrap 5.2.3, jQuery 3.7.1, Font Awesome 6.5.2, Highlight.js 11.9.0, Select2 4.1.0-rc.0, select2-bootstrap-5-theme 1.3.0 y Popper 2.11.6.

## Dependencias y repositorios

`composer.json` exige `alxarafe/alxarafe ^0.6.7` y no declara `repositories`. `composer.lock` fija versiones publicadas/dist, no ramas ni enlaces locales:

| Paquete | Versión bloqueada | Referencia |
|---|---:|---|
| `alxarafe/alxarafe` | v0.6.9 | `be75df84b8bbc9a83c662e0c275eee2f6d81b02c` |
| `alxarafe/resource-controller` | 0.2.2 | `e7dd6b0edd88ecc82adb0c55504c15d6e3ad53b2` |
| `alxarafe/resource-eloquent` | 0.1.2 | `c90ac127e64a07f95ad918a7e8c0a55fc81aa6d7` |

Docker monta además el repositorio hermano `../alxarafe` en `/var/www/alxarafe`, pero la instalación Composer inspeccionada reside en `vendor/` y conserva metadatos de distribución publicada. Existen repositorios locales hermanos de Alxarafe y resource-controller; no son repositorios Composer `path` en este proyecto.

Hay cambios previos del usuario en `composer.lock`, `templates/partial/head.blade.php`, `public_html/themes/cyberpunk/css/default.css`, `UpdateService.php` y otros archivos. No se han tocado.

## Matriz ejecutada

| Área | Ruta | Temas | Anchuras |
|---|---|---|---|
| Portada | `/` | Default, Cyberpunk | 360, 390, 768, 1024, 1440 |
| Listado | `/blog` | Default, Cyberpunk | 360, 390, 768, 1024, 1440 |
| Artículo | `/blog/prueba-hexagonal` | Default; estructura equivalente comprobada en Cyberpunk | 360, 390, 768, 1024, 1440 |
| Página | `/el-framework-alxarafe` | Default, Cyberpunk | 360, 390, 768, 1024, 1440 |
| Login/formulario | `?module=Admin&controller=Auth` | Default, Cyberpunk | 360, 390, 768, 1024, 1440 |
| Administración | `index.php`, Post, PageAdmin, Menu, Tag, Config y edición Post | Cyberpunk autenticado; Default bloqueado por login | 360, 390, 768, 1024, 1440 |
| resource-controller | Tag/Config y bundle publicado | Cyberpunk autenticado; Default bloqueado por login | 360, 390, 768, 1024, 1440 |

## Hallazgos

### CHR-01 — Login Default no renderiza el formulario

- Prioridad: **bloquea el uso móvil** (y escritorio).
- Afecta: Default, 360/390/768/1024/1440.
- Ruta: `?module=Admin&controller=Auth`.
- Evidencia: [`default-login-360.png`](evidence/default-login-360.png), [`default-login-1440.png`](evidence/default-login-1440.png). Se ve el texto `...::component.card` en vez de la tarjeta/formulario; no existen controles utilizables. A 360 el documento mide 389 px y a 390 mide 405 px.
- Propietario: **Alxarafe**, resolución de componentes/plantilla `Modules/Admin/Templates/page/login.blade.php` y componente `component.card`. Chascarrillo aporta el layout parcial, pero el fallo ocurre en el componente instalado.
- Aceptación: aparecen usuario, contraseña y botón; se puede iniciar sesión con teclado y tacto; `scrollWidth <= innerWidth` en las cinco anchuras y ambos temas.

### CHR-02 — Tablas administrativas móviles no presentan una experiencia operativa clara

- Prioridad: **afecta significativamente**.
- Afecta: Cyberpunk confirmado en Post, PageAdmin, Menu y Tag; Default pendiente tras CHR-01.
- Rutas: controladores `Post`, `PageAdmin`, `Menu`, `Tag`.
- Evidencia: [`posts-360.png`](evidence/posts-360.png), [`pages-390.png`](evidence/pages-390.png), [`menus-360.png`](evidence/menus-360.png), [`tags-768.png`](evidence/tags-768.png). Anchuras tabla/área útil: Post 940/334 px a 360 y 940/405 px a 768; Page 628/312 y 628/383; Menu 430/334; Tag 634/334. Las columnas y acciones quedan fuera de la primera vista; el desplazamiento, aunque contenido, no tiene indicación visual.
- Propietario: **Chascarrillo** para Post/PageAdmin/Menu (`templates/*/index|edit.blade.php`); **Alxarafe/resource-controller** para listados genéricos como Tag. No es Bootstrap: `.table-responsive` funciona como contenedor, pero no resuelve prioridad de columnas ni alcanzabilidad de acciones.
- Aceptación: sin desbordamiento global; desplazamiento horizontal táctil evidente o representación móvil; columna de acciones alcanzable; foco visible; todas las filas se pueden editar a 360 px.

### CHR-03 — Navegación Default desborda en el ancho intermedio de 1024 px

- Prioridad: **afecta significativamente**.
- Afecta: Default a 1024 px en portada, blog, página y cabecera administrativa pública.
- Evidencia: [`default-home-1024.png`](evidence/default-home-1024.png), [`default-blog-1024.png`](evidence/default-blog-1024.png). `scrollWidth=1039` con `innerWidth=1024`; los elementos causantes son un `LI`, su contenedor y un botón de herramientas. En 360/390 no hay desbordamiento global, pero el texto de acceso aparece visualmente truncado en la cabecera.
- Propietario: **Chascarrillo**, `templates/partial/user_menu.blade.php` y reglas inline de `templates/partial/head.blade.php`.
- Aceptación: navegación y herramientas accesibles sin recorte ni scroll horizontal a 360, 390, 768, 1024 y 1440; los nombres visibles o con etiqueta accesible equivalente.

### CHR-04 — Producción documentada no sirve las rutas de Chascarrillo

- Prioridad: **bloquea el uso móvil**, pero no es un defecto responsive.
- Afecta: producción, Cyberpunk observable, todos los anchos.
- Ruta: `https://alxarafe.com`.
- Evidencia: HTTP 302 hacia `Admin.Error` con mensaje de controlador `FrameworkTest::Test` inexistente; la página final carga `/themes/cyberpunk/css/default.css`.
- Propietario: **despliegue/configuración de Chascarrillo** hasta confirmar si la URL del README está obsoleta. No se atribuye al framework sin más evidencia.
- Aceptación: la URL oficial documentada responde 200 y permite recorrer portada, blog, artículo y login; README y despliegue coinciden.

### CHR-05 — Select2, pestañas y modales requieren cierre de validación en Default

- Prioridad: **mejora recomendable** una vez resuelto CHR-01; no ampliar ahora.
- Afecta: Config/ediciones administrativas.
- Evidencia: [`config-360.png`](evidence/config-360.png) y [`config-1440.png`](evidence/config-1440.png) en Cyberpunk. Se detecta un Select2 inicializado y cerrado sin desbordamiento global. No había modal abierto ni componente `.modal` en las rutas capturadas; no se observó fallo estático de pestañas.
- Propietario potencial: inicialización en **Chascarrillo** (`templates/partial/footer.blade.php`), estilos de tema en **Alxarafe**, componente descriptor en **resource-controller**, librería en **dependencia externa** Select2. No asignar defecto hasta reproducirlo.
- Aceptación: desplegable abierto permanece dentro del viewport y operable por teclado/tacto; pestañas visibles y activables; cualquier selector modal cabe, desplaza su cuerpo y mantiene cerrar/confirmar accesibles a 360 px.

### CHR-06 — DebugBar contamina y reduce el viewport de la demo

- Prioridad: **no actuar** dentro de la corrección responsive.
- Afecta: demo local, ambos temas.
- Evidencia: visible al pie de las capturas; `security.debug=1`.
- Propietario: **configuración Chascarrillo/dependencia externa php-debugbar**.
- Aceptación: en producción está desactivada; en desarrollo se acepta y se excluye de criterios visuales.

## Comprobaciones sin defecto reproducido

- Portada, listado público, artículo real y página estática: sin overflow horizontal global a 360, 390 y 768 px.
- Textos de contenido: envuelven; no se detectó corte en cuerpo de artículo/listado.
- Imágenes: no se detectó deformación en las rutas con contenido disponible.
- Botones públicos: permanecen dentro del viewport en las capturas móviles.
- Cyberpunk: no presenta el desbordamiento global específico de 1024 px medido en Default, aunque conserva el problema de densidad de tablas administrativas.

## Restricciones y siguiente verificación

La autenticación Default rota impidió afirmar el comportamiento interactivo de sus CRUD, Select2, pestañas y modales. No debe maquillarse esa ausencia como resultado positivo: después de CHR-01 se repite la misma matriz administrativa, sin aumentar alcance. La ruta de artículo inicialmente usada por la automatización era inexistente; quedó reemplazada por el slug real y solo las capturas `default-article-real-*` cuentan como evidencia del artículo.
