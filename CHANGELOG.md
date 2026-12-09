# Changelog

Todas las novedades notables de este proyecto se documentan en este fichero.

El formato se basa en [Keep a Changelog](https://keepachangelog.com/es/1.1.0/),
y este proyecto sigue [Versionado Semántico](https://semver.org/lang/es/).

## [Unreleased]

## [1.8.0] - 2026-12-09

### Cambiado

- La configuración del plugin pasa de Ajustes > TIMP Events a un menú propio, TIMP Events, en el menú lateral justo encima de Apariencia

## [1.7.0] - 2026-11-25

### Cambiado

- El registro de errores muestra cada incidencia con su inicio y su fin (cuando TIMP vuelve a responder bien), cuántas veces falló y la hora del último fallo; un mismo error ya no se parte en varias filas por cambiar de semana o intercalarse con otros

## [1.6.0] - 2026-11-21

### Cambiado

- Requiere WordPress 6.1 o superior (antes 5.0), la primera versión compatible con PHP 8.2

### Corregido

- Las actualizaciones desde GitHub también se detectan en segundo plano (WP-Cron) y desde MainWP, no solo al entrar en el escritorio de WordPress

## [1.5.1] - 2026-11-21

### Cambiado

- Las actualizaciones automáticas desde GitHub usan Plugin Update Checker 6.0 (antes 5.7), que corrige avisos de seguridad de su librería Markdown
- Probado con WordPress 7.1

## [1.5.0] - 2026-11-07

### Añadido

- Registro de errores en Ajustes > TIMP Events: muestra los últimos 50 errores al conectar con TIMP (también los que ven los visitantes en el calendario), con fecha, origen, detalles y número de repeticiones, y un botón para vaciarlo
- Se registran también los fallos de una actividad concreta, que antes hacían desaparecer sus sesiones del calendario sin dejar rastro

### Cambiado

- El log de PHP ya no recibe dos líneas por cada carga correcta del calendario; solo errores, con prefijo `[TIMP]` e incluyendo los detalles

## [1.4.1] - 2026-10-21

### Corregido

- Corrige el autor del plugin mostrado en WordPress: ahora aparece "Planea Soluciones" en vez de un nombre personal
- Añade `readme.txt` para que WordPress muestre la descripción y el historial de cambios en "Ver detalles" del plugin

## [1.4.0] - 2026-10-21

### Añadido

- Actualizaciones automáticas desde el propio WordPress: al publicar una nueva Release en GitHub, el admin ve el aviso habitual de "Hay una nueva versión disponible" y puede actualizar con un clic, sin descargar ni subir el ZIP a mano

## [1.3.5] - 2026-10-21

### Corregido

- Corrige mensajes de "Error de conexión" intermitentes: se añade caché temporal (5 min) de las sesiones para reducir las llamadas a la API de TIMP y se blinda el parseo ante datos incompletos
- Los mensajes de error ahora distinguen entre timeout, fallo de red y respuesta inválida del servidor, en vez de un mensaje genérico
- Corrige una pérdida silenciosa de sesiones cuando una actividad tiene admissions repartidas en varias páginas de la API

## [1.3.4] - 2026-03-04

### Cambiado

- Mueve botón Reservar a la misma línea que duración y aforo para reducir altura de tarjetas

## [1.3.3] - 2026-03-02

### Corregido

- Corrige versión incorrecta a 1.3.2 generada por workflow con regex fallida

## [1.3.2] - 2026-03-02

### Cambiado

- Elimina badge 'Pocas plazas', solo se muestra badge en clases completas

## [1.3.1] - 2026-02-17

### Cambiado

- Mejora de indentación en código HTML del formulario de configuración
- Limpieza de comentarios obsoletos en botones de navegación
- Agregada clase `timp-nav-btn` a botones de navegación para mejor control de estilos
- Corrección de formato de código para mejor legibilidad

## [1.3.0] - 2026-02-17

### Añadido

- Detección automática de centros autorizados
- Selector desplegable para centros
- Función de prueba de conexión en panel de administración
- Botón para obtener centros autorizados
- Mejor manejo de errores con detalles específicos
- Configuración de URL de reservas
- Logs de debugging mejorados

## [1.0.0] - 2026-02-16

### Añadido

- Primera versión del plugin
- Integración con API de TIMP v1
- Navegación por semanas
- Selector de días
- Vista responsive
- Shortcode `[timp_events]`
