=== TIMP Events Viewer ===
Contributors: planeasoluciones
Tags: timp, eventos, reservas, pilates, calendario
Requires at least: 6.1
Tested up to: 7.1
Requires PHP: 8.2
Stable tag: 1.8.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Muestra las sesiones/eventos de un centro de TIMP en tu web, con navegación por semanas y selector de día.

== Description ==

TIMP Events Viewer integra la API REST de TIMP (app de gestión para centros deportivos) con WordPress. Inserta el shortcode `[timp_events]` en cualquier página o entrada y muestra las sesiones del centro con:

* Navegación por semanas (anterior / siguiente)
* Selector de día (L-S) con indicador de días sin sesiones
* Instructor, sala, duración y plazas disponibles por sesión
* Badges de "Completa" / "Cancelada"
* Botón de reserva configurable, enlazando a la web de reservas de TIMP
* Descripciones de actividad expandibles

Desarrollado y mantenido por [Planea Soluciones](https://planeasoluciones.com).

== Installation ==

1. Sube la carpeta `timp-events-viewer` a `/wp-content/plugins/`, o instala el ZIP desde **Plugins > Añadir nuevo > Subir plugin**.
2. Activa el plugin.
3. Ve a **TIMP Events** en el menú lateral (justo encima de Apariencia) e introduce tu API Access Key (desde [developers.timp.pro](https://developers.timp.pro)).
4. Selecciona el centro autorizado de la lista desplegable (se detecta automáticamente).
5. Inserta el shortcode `[timp_events]` en cualquier página o entrada.

Detalles completos de configuración y de la API de TIMP en el [README del repositorio](https://github.com/PlaneaSoluciones/timp-events-viewer).

== Frequently Asked Questions ==

= No aparecen sesiones =

Verifica que el centro haya autorizado tu aplicación en el panel de TIMP y que la API Access Key sea correcta. Usa el botón "Probar Conexión" del menú TIMP Events para diagnosticarlo y revisa el "Registro de errores" de esa misma página, que guarda los últimos errores de conexión con TIMP aunque nadie los haya notificado.

= ¿Se actualiza solo? =

Sí, desde la versión 1.4.0 el plugin comprueba las Releases de GitHub y muestra el aviso de actualización habitual de WordPress.

== Changelog ==

= 1.8.0 =
* La configuración del plugin pasa de Ajustes > TIMP Events a un menú propio, TIMP Events, en el menú lateral justo encima de Apariencia

= 1.7.0 =
* El registro de errores muestra cada incidencia con su inicio y su fin (cuando TIMP vuelve a responder bien), cuántas veces falló y la hora del último fallo; un mismo error ya no se parte en varias filas por cambiar de semana o intercalarse con otros

= 1.6.0 =
* Requiere WordPress 6.1 o superior (antes 5.0), la primera versión compatible con PHP 8.2
* Las actualizaciones desde GitHub también se detectan en segundo plano (WP-Cron) y desde MainWP, no solo al entrar en el escritorio de WordPress

= 1.5.1 =
* Las actualizaciones automáticas desde GitHub usan Plugin Update Checker 6.0 (antes 5.7), que corrige avisos de seguridad de su librería Markdown
* Probado con WordPress 7.1

= 1.5.0 =
* Registro de errores en Ajustes > TIMP Events con los últimos 50 errores de conexión con TIMP (incluidos los que ven los visitantes), agrupando repetidos y con botón para vaciarlo
* Se registran también los fallos de una actividad concreta, que antes hacían desaparecer sus sesiones sin dejar rastro
* El log de PHP solo recibe errores (prefijo [TIMP], con detalles), no las cargas correctas

= 1.4.1 =
* Corrige el autor del plugin mostrado en WordPress (ahora "Planea Soluciones")
* Añade este readme.txt para que WordPress muestre descripción e historial de cambios en "Ver detalles"

= 1.4.0 =
* Actualizaciones automáticas desde el propio WordPress al publicar una nueva Release en GitHub

= 1.3.5 =
* Corrige mensajes de "Error de conexión" intermitentes añadiendo caché temporal (5 min) y blindando el parseo ante datos incompletos de la API
* Mensajes de error más específicos (timeout / fallo de red / respuesta inválida)
* Corrige una pérdida silenciosa de sesiones por paginación no gestionada

= 1.3.4 =
* Mueve el botón Reservar a la misma línea que duración y aforo

= 1.3.3 =
* Corrige versión incorrecta a 1.3.2 generada por workflow con regex fallida

= 1.3.2 =
* Elimina el badge "Pocas plazas"; solo se muestra badge en clases completas

= 1.3.1 =
* Mejoras de indentación y formato de código

= 1.3.0 =
* Detección automática de centros autorizados y selector desplegable
* Función de prueba de conexión en el panel de administración
* Configuración de URL de reservas

= 1.0.0 =
* Primera versión del plugin
