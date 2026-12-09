<?php

/**
 * Plugin Name: TIMP Events Viewer
 * Plugin URI: https://github.com/PlaneaSoluciones/timp-events-viewer/
 * Description: Muestra eventos de TIMP con navegación por semanas
 * Version: 1.7.0
 * Requires at least: 6.1
 * Requires PHP: 8.2
 * Author: Planea Soluciones
 * Author URI: https://planeasoluciones.com
 * License: GPL v2 or later
 * Text Domain: timp-events
 */

// Evitar acceso directo
if (!defined('ABSPATH')) {
    exit;
}

// Comprobación de actualizaciones contra las Releases de GitHub (Plugin Update Checker).
// El ZIP adjunto a cada Release ya lo genera release-php.yml sin ficheros de desarrollo.
// Se carga en todas las peticiones, no solo en wp-admin: WP-Cron y la sincronización de MainWP
// también tienen que ver la actualización.
if (file_exists(__DIR__ . '/vendor/autoload.php')) {
    require_once __DIR__ . '/vendor/autoload.php';

    $timp_events_update_checker = \YahnisElsts\PluginUpdateChecker\v6\PucFactory::buildUpdateChecker(
        'https://github.com/PlaneaSoluciones/timp-events-viewer/',
        __FILE__,
        'timp-events-viewer'
    );

    // getVcsApi() devuelve el tipo base Vcs\Api; enableReleaseAssets() solo existe en la
    // implementación concreta de GitHub, cuyo nombre de clase real vive en un namespace
    // versionado interno de la librería (ej. v6p0) que cambia con cada actualización —
    // por eso no se puede comprobar con instanceof sin acoplarse a esa versión interna.
    // @phpstan-ignore method.notFound
    $timp_events_update_checker->getVcsApi()->enableReleaseAssets();
}

class TIMP_Events_Plugin
{

    private $api_url = 'https://api.timp.pro/api';

    // Opción donde se guardan los últimos errores de conexión con TIMP (visibles en Ajustes)
    const ERROR_LOG_OPTION = 'timp_error_log';

    // Máximo de entradas que se conservan en el registro de errores
    const ERROR_LOG_MAX = 50;

    public function __construct()
    {
        add_action('admin_menu', array($this, 'add_admin_menu'));
        add_action('admin_init', array($this, 'register_settings'));
        add_action('admin_init', array($this, 'handle_test_connection'));
        add_action('admin_init', array($this, 'handle_fetch_centers'));
        add_action('admin_init', array($this, 'handle_clear_error_log'));
        add_shortcode('timp_events', array($this, 'render_events_shortcode'));
        add_action('wp_enqueue_scripts', array($this, 'enqueue_scripts'));
        add_action('wp_ajax_timp_get_events', array($this, 'ajax_get_events'));
        add_action('wp_ajax_nopriv_timp_get_events', array($this, 'ajax_get_events'));
    }

    // Menú de administración
    public function add_admin_menu()
    {
        add_menu_page(
            'TIMP Events Settings',
            'TIMP Events',
            'manage_options',
            'timp-events',
            array($this, 'settings_page'),
            'dashicons-clock',
            58.9
        );
    }

    // Registrar ajustes
    public function register_settings()
    {
        register_setting('timp_events_settings', 'timp_api_key', array('sanitize_callback' => 'sanitize_text_field'));
        register_setting('timp_events_settings', 'timp_center_uuid', array('sanitize_callback' => 'sanitize_text_field'));
        register_setting('timp_events_settings', 'timp_booking_url', array('sanitize_callback' => 'esc_url_raw'));
    }

    // Manejar obtención de centros
    public function handle_fetch_centers()
    {
        if (!isset($_POST['timp_fetch_centers']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_wpnonce'] ?? '')), 'timp_fetch_centers_nonce')) {
            return;
        }

        $api_key = get_option('timp_api_key');

        if (empty($api_key)) {
            add_settings_error(
                'timp_events_settings',
                'timp_fetch_error',
                'Por favor, configura primero el API Access Key',
                'error'
            );
            return;
        }

        $centers = $this->get_authorized_centers();

        if (isset($centers['error'])) {
            $this->log_error('Obtener centros', $centers['error'], $centers['details'] ?? '');
            add_settings_error('timp_events_settings', 'timp_fetch_error', $centers['error'], 'error');
        } else {
            $this->resolve_errors(array('Obtener centros'));
            $count = is_array($centers) ? count($centers) : 0;
            $center_names = array_map(function ($c) {
                return $c['name'];
            }, $centers);
            add_settings_error(
                'timp_events_settings',
                'timp_fetch_success',
                '¡Centros obtenidos! (' . $count . '): ' . implode(', ', $center_names),
                'success'
            );
        }
    }

    // Manejar prueba de conexión
    public function handle_test_connection()
    {
        if (!isset($_POST['timp_test_connection']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_wpnonce'] ?? '')), 'timp_test_connection_nonce')) {
            return;
        }

        $api_key = get_option('timp_api_key');
        $center_uuid = get_option('timp_center_uuid');

        if (empty($api_key)) {
            add_settings_error(
                'timp_events_settings',
                'timp_test_error',
                'Por favor, configura primero el API Access Key',
                'error'
            );
            return;
        }

        if (empty($center_uuid)) {
            add_settings_error(
                'timp_events_settings',
                'timp_test_error',
                'Por favor, selecciona o introduce el UUID del Centro',
                'error'
            );
            return;
        }

        // Probar conexión con fechas de esta semana
        $start_date = date('Y-m-d', strtotime('monday this week'));
        $end_date = date('Y-m-d', strtotime('sunday this week'));

        $result = $this->get_all_sessions($center_uuid, $start_date, $end_date);

        if (isset($result['error'])) {
            $this->log_error('Prueba de conexión', $result['error'], $result['details'] ?? '');
            $error_msg = '<strong>Error de conexión:</strong><br>' . esc_html($result['error']);
            if (isset($result['details'])) {
                $error_msg .= '<br><br><strong>Detalles:</strong><br>' . esc_html($result['details']);
            }
            add_settings_error('timp_events_settings', 'timp_test_error', $error_msg, 'error');
        } else {
            $count = is_array($result) ? count($result) : 0;
            add_settings_error(
                'timp_events_settings',
                'timp_test_success',
                '¡Conexión exitosa! Se encontraron ' . $count . ' sesiones para esta semana.',
                'success'
            );
        }
    }

    /**
     * Registra un error de conexión con TIMP.
     *
     * Se guarda en la opción ERROR_LOG_OPTION (consultable desde el menú TIMP Events) y
     * también en el log de PHP con el prefijo [TIMP]. Si el error es idéntico al último
     * registrado, solo se incrementa su contador para no llenar el registro con repeticiones
     * (cada visitante que abre el calendario durante una caída generaría una entrada).
     *
     * @param string               $context Dónde ocurrió (calendario, prueba de conexión...).
     * @param string               $message Mensaje de error.
     * @param string               $details Detalles adicionales, si los hay.
     * @param array<string,string> $extra   Datos de contexto (semana, actividad...).
     */
    private function log_error($context, $message, $details = '', $extra = array())
    {
        $log = get_option(self::ERROR_LOG_OPTION, array());
        if (!is_array($log)) {
            $log = array();
        }

        $now = current_time('mysql');
        $key = $this->error_group_key($context, $message, $details, $extra);
        $entry = null;

        // Mientras un error siga sin resolverse, cada repetición suma al mismo grupo (aunque
        // entre medias haya otros errores o cambie la semana consultada) y pasa a ser el más reciente.
        foreach ($log as $i => $item) {
            if (is_array($item) && empty($item['resolved']) && $this->error_group_key($item['context'], $item['message'], $item['details'], (array) $item['extra']) === $key) {
                $entry = $item;
                unset($log[$i]);
                break;
            }
        }

        if ($entry === null) {
            $entry = array(
                'time' => $now,
                'count' => 0,
                'resolved' => '',
                'context' => $context,
                'message' => $message,
                'details' => $details
            );
        }
        $entry['count']++;
        $entry['last_seen'] = $now;
        $entry['extra'] = $extra;

        $log[] = $entry;
        $log = array_slice(array_values($log), -self::ERROR_LOG_MAX);

        update_option(self::ERROR_LOG_OPTION, $log, false);

        $line = '[TIMP] ' . $context . ': ' . $message;
        if ($details !== '') {
            $line .= ' | ' . $details;
        }
        foreach ($extra as $key => $value) {
            $line .= ' | ' . $key . '=' . $value;
        }
        // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- copia también al log de PHP del servidor
        error_log($line);
    }

    // La semana no cuenta para agrupar: un fallo de conexión es el mismo consulte la semana que consulte
    private function error_group_key($context, $message, $details, $extra)
    {
        unset($extra['semana']);
        ksort($extra);
        return wp_json_encode(array($context, $message, $details, $extra));
    }

    /**
     * Marca como resueltos los errores abiertos de esos orígenes cuando TIMP vuelve a responder bien.
     *
     * @param string[]             $contexts Orígenes que ya funcionan.
     * @param array<string,string> $extra    Si se indica, solo los errores con esos datos (p. ej. una actividad).
     */
    private function resolve_errors($contexts, $extra = array())
    {
        $log = get_option(self::ERROR_LOG_OPTION, array());
        if (!is_array($log) || empty($log)) {
            return;
        }

        $changed = false;
        foreach ($log as $i => $item) {
            if (!is_array($item) || !empty($item['resolved']) || !in_array($item['context'], $contexts, true)) {
                continue;
            }
            if (array_diff_assoc($extra, (array) $item['extra'])) {
                continue;
            }
            $log[$i]['resolved'] = current_time('mysql');
            $changed = true;
        }

        if ($changed) {
            update_option(self::ERROR_LOG_OPTION, $log, false);
        }
    }

    // Vaciar el registro de errores desde la página de ajustes
    public function handle_clear_error_log()
    {
        if (!isset($_POST['timp_clear_error_log']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_wpnonce'] ?? '')), 'timp_clear_error_log_nonce')) {
            return;
        }

        if (!current_user_can('manage_options')) {
            return;
        }

        delete_option(self::ERROR_LOG_OPTION);
        add_settings_error('timp_events_settings', 'timp_log_cleared', 'Registro de errores vaciado.', 'success');
    }

    // Tarjeta con los últimos errores registrados
    private function render_error_log()
    {
        $log = get_option(self::ERROR_LOG_OPTION, array());
        if (!is_array($log)) {
            $log = array();
        }
        $log = array_reverse($log);
    ?>
        <div class="card" style="margin-top: 20px; max-width: none;">
            <h2>📜 Registro de errores</h2>
            <p>Últimos <?php echo (int) self::ERROR_LOG_MAX; ?> errores al conectar con TIMP (los más recientes primero), incluidos los que ven los visitantes en el calendario. Un mismo error cuenta como una sola incidencia hasta que TIMP vuelve a responder bien: ese momento es el «Fin».</p>
            <?php if (empty($log)): ?>
                <p><em>No hay errores registrados.</em></p>
            <?php else: ?>
                <table class="widefat striped">
                    <thead>
                        <tr>
                            <th>Inicio</th>
                            <th>Fin</th>
                            <th>Veces</th>
                            <th>Error</th>
                            <th>Detalles</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($log as $entry): ?>
                            <tr>
                                <td><?php echo esc_html($entry['time']); ?></td>
                                <td>
                                    <?php if (!empty($entry['resolved'])): ?>
                                        <?php echo esc_html($entry['resolved']); ?>
                                    <?php else: ?>
                                        <strong style="color: #b32d2e;">Sin resolver</strong>
                                    <?php endif; ?>
                                    <?php if ($entry['count'] > 1): ?>
                                        <br><small>último fallo: <?php echo esc_html($entry['last_seen']); ?></small>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo (int) $entry['count']; ?></td>
                                <td>
                                    <?php echo esc_html($entry['message']); ?>
                                    <br><small><?php echo esc_html($entry['context']); ?></small>
                                </td>
                                <td>
                                    <?php echo esc_html($entry['details']); ?>
                                    <?php foreach ((array) $entry['extra'] as $key => $value): ?>
                                        <br><small><?php echo esc_html(('semana' === $key && $entry['count'] > 1 ? 'última semana' : $key) . ': ' . $value); ?></small>
                                    <?php endforeach; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <form method="post" action="" style="margin-top: 10px;">
                    <?php wp_nonce_field('timp_clear_error_log_nonce'); ?>
                    <input type="submit" name="timp_clear_error_log" class="button button-secondary" value="Vaciar registro">
                </form>
            <?php endif; ?>
        </div>
    <?php
    }

    // Página de configuración
    public function settings_page()
    {
        // Obtener centros autorizados si hay API key
        $api_key = get_option('timp_api_key');
        $centers = array();
        if (!empty($api_key)) {
            $centers_result = $this->get_authorized_centers();
            if (!isset($centers_result['error'])) {
                $centers = $centers_result;
            }
        }
?>
        <div class="wrap">
            <h1>TIMP Events - Configuración</h1>
            <?php
            // Fuera de Ajustes, WordPress no muestra solo el aviso de «Ajustes guardados».
            settings_errors();
            ?>

            <form method="post" action="options.php">
                <?php
                settings_fields('timp_events_settings');
                do_settings_sections('timp_events_settings');
                ?>
                <table class="form-table">
                    <tr>
                        <th scope="row">
                            <label for="timp_api_key">API Access Key</label>
                        </th>
                        <td>
                            <input type="text"
                                id="timp_api_key"
                                name="timp_api_key"
                                value="<?php echo esc_attr(get_option('timp_api_key')); ?>"
                                class="regular-text">
                            <p class="description">Introduce tu API Access Key desde <a href="https://developers.timp.pro" target="_blank">developers.timp.pro</a></p>
                        </td>
                    </tr>
                    <?php if (!empty($centers) && is_array($centers)): ?>
                        <tr>
                            <th scope="row">
                                <label for="timp_center_uuid">Centro</label>
                            </th>
                            <td>
                                <select id="timp_center_uuid" name="timp_center_uuid" class="regular-text">
                                    <option value="">-- Selecciona un centro --</option>
                                    <?php foreach ($centers as $center): ?>
                                        <option value="<?php echo esc_attr($center['uuid']); ?>"
                                            <?php selected(get_option('timp_center_uuid'), $center['uuid']); ?>>
                                            <?php echo esc_html($center['name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <p class="description">✅ Centros autorizados detectados automáticamente</p>
                            </td>
                        </tr>
                    <?php else: ?>
                        <tr>
                            <th scope="row">
                                <label for="timp_center_uuid">UUID del Centro</label>
                            </th>
                            <td>
                                <input type="text"
                                    id="timp_center_uuid"
                                    name="timp_center_uuid"
                                    value="<?php echo esc_attr(get_option('timp_center_uuid')); ?>"
                                    class="regular-text">
                                <p class="description">UUID del centro (se detectará automáticamente al guardar el API Key)</p>
                            </td>
                        </tr>
                    <?php endif; ?>
                    <tr>
                        <th scope="row">
                            <label for="timp_booking_url">URL de Reservas</label>
                        </th>
                        <td>
                            <input type="url"
                                id="timp_booking_url"
                                name="timp_booking_url"
                                value="<?php echo esc_attr(get_option('timp_booking_url')); ?>"
                                class="regular-text"
                                placeholder="https://web.timp.pro/home/XXXX/branch_building/siblings">
                            <p class="description">URL de la web de reservas de TIMP. Se encuentra en el panel de TIMP: Módulos > Web de reservas. Si se configura, aparecerá un botón "Reservar" en cada sesión disponible.</p>
                        </td>
                    </tr>
                </table>
                <?php submit_button(); ?>
            </form>

            <?php if (!empty($api_key) && empty($centers)): ?>
                <div class="card" style="margin-top: 20px; border-left: 4px solid #ffc107;">
                    <h2>🔄 Detectar Centros</h2>
                    <p>Después de guardar tu API Access Key, usa este botón para detectar los centros autorizados:</p>
                    <form method="post" action="">
                        <?php wp_nonce_field('timp_fetch_centers_nonce'); ?>
                        <input type="submit" name="timp_fetch_centers" class="button button-secondary" value="Obtener Centros Autorizados">
                    </form>
                </div>
            <?php endif; ?>

            <div class="card" style="margin-top: 20px;">
                <h2>🧪 Probar Conexión</h2>
                <p>Usa este botón para verificar que tu API Access Key y Centro están configurados correctamente:</p>
                <form method="post" action="">
                    <?php wp_nonce_field('timp_test_connection_nonce'); ?>
                    <input type="submit" name="timp_test_connection" class="button button-secondary" value="Probar Conexión a la API">
                </form>
            </div>

            <?php $this->render_error_log(); ?>

            <div class="card">
                <h2>📋 Instrucciones de Configuración</h2>
                <ol>
                    <li><strong>Crear cuenta de desarrollador:</strong> Regístrate en <a href="https://developers.timp.pro" target="_blank">developers.timp.pro</a></li>
                    <li><strong>Obtener API Access Key:</strong> Una vez registrado, copia tu API Access Key desde el panel de desarrolladores</li>
                    <li><strong>Autorizar el centro (CRÍTICO):</strong>
                        <ul style="margin-top: 10px;">
                            <li>En la pestaña "Centro" del panel de desarrolladores encontrarás un enlace de autorización</li>
                            <li>El administrador del centro debe abrir ese enlace mientras está logueado en TIMP</li>
                            <li>El sistema mostrará una opción de autorización que debe aprobar</li>
                            <li><strong>Sin esta autorización, no podrás acceder a los datos del centro</strong></li>
                        </ul>
                    </li>
                    <li><strong>Configurar el plugin:</strong>
                        <ul style="margin-top: 10px;">
                            <li>Introduce tu API Access Key arriba</li>
                            <li>Guarda los cambios</li>
                            <li>Los centros autorizados se detectarán automáticamente</li>
                            <li>Selecciona el centro de la lista desplegable</li>
                        </ul>
                    </li>
                    <li><strong>Probar conexión:</strong> Usa el botón "Probar Conexión" abajo para verificar</li>
                    <li><strong>Usar shortcode:</strong> Inserta <code>[timp_events]</code> en cualquier página</li>
                </ol>
                <div style="background: #d1ecf1; border-left: 4px solid #17a2b8; padding: 12px; margin-top: 15px;">
                    <strong>✨ Nuevo:</strong> El plugin ahora detecta automáticamente los centros autorizados. No necesitas buscar manualmente el UUID del centro.
                </div>
            </div>

            <div class="card">
                <h2>🔧 Uso del Shortcode</h2>
                <p>Usa el siguiente shortcode en cualquier página o entrada:</p>
                <code>[timp_events]</code>
                <p>Con parámetros opcionales:</p>
                <code>[timp_events limit="50"]</code>
            </div>
        </div>
    <?php
    }

    // Encolar scripts y estilos
    public function enqueue_scripts()
    {
        global $post;

        // Verificar si hay shortcode en el contenido del post o si estamos en modo de edición
        $has_shortcode = false;

        if (is_singular() && !empty($post)) {
            // Verificar en el contenido normal
            $has_shortcode = has_shortcode($post->post_content, 'timp_events');

            // Verificar en meta fields de Divi/otros builders
            if (!$has_shortcode) {
                $meta = get_post_meta($post->ID);
                foreach ($meta as $values) {
                    foreach ($values as $v) {
                        if (str_contains($v, '[timp_events')) {
                            $has_shortcode = true;
                            break 2;
                        }
                    }
                }
            }
        }

        // También cargar si hay el parámetro de página (para debugging)
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- solo activa un flag de depuración, no procesa datos del formulario
        if (isset($_GET['timp_debug'])) {
            $has_shortcode = true;
        }

        if ($has_shortcode || is_page()) { // Cargar en todas las páginas por ahora para debugging
            wp_enqueue_style('timp-events-style', plugin_dir_url(__FILE__) . 'css/timp-events.css', array(), '1.0.3');
            wp_enqueue_script('timp-events-script', plugin_dir_url(__FILE__) . 'js/timp-events.js', array('jquery'), '1.0.3', true);

            wp_localize_script('timp-events-script', 'timpEvents', array(
                'ajaxurl' => admin_url('admin-ajax.php'),
                'nonce' => wp_create_nonce('timp_events_nonce'),
                'bookingUrl' => get_option('timp_booking_url', '')
            ));
        }
    }

    // Obtener centros autorizados
    private function get_authorized_centers()
    {
        $api_key = get_option('timp_api_key');

        if (empty($api_key)) {
            return array('error' => 'API Access Key no configurada');
        }

        $url = $this->api_url . '/timp/v1/branch_buildings';

        $response = wp_remote_get($url, array(
            'headers' => array(
                'Api-Access-Key' => $api_key,
                'Accept' => 'application/timp.timp-v1'
            ),
            'timeout' => 15
        ));

        if (is_wp_error($response)) {
            return array('error' => $response->get_error_message());
        }

        $status_code = wp_remote_retrieve_response_code($response);

        if ($status_code !== 200) {
            return array(
                'error' => 'Error al obtener centros: ' . $status_code,
                'details' => 'Verifica tu API Access Key'
            );
        }

        $body = wp_remote_retrieve_body($response);
        return json_decode($body, true);
    }

    // Obtener actividades de un centro
    private function get_center_activities($center_uuid)
    {
        $api_key = get_option('timp_api_key');

        if (empty($api_key)) {
            return array('error' => 'API Access Key no configurada');
        }

        $url = $this->api_url . '/timp/v1/branch_buildings/' . $center_uuid . '/activities';

        $response = wp_remote_get($url, array(
            'headers' => array(
                'Api-Access-Key' => $api_key,
                'Accept' => 'application/timp.timp-v1'
            ),
            'timeout' => 15
        ));

        if (is_wp_error($response)) {
            return array('error' => $response->get_error_message());
        }

        $status_code = wp_remote_retrieve_response_code($response);

        if ($status_code !== 200) {
            return array('error' => 'Error al obtener actividades: ' . $status_code);
        }

        $body = wp_remote_retrieve_body($response);
        return json_decode($body, true);
    }

    // Obtener admissions (sesiones) de una actividad
    private function get_activity_admissions($activity_uuid, $date_from, $date_to)
    {
        $api_key = get_option('timp_api_key');

        if (empty($api_key)) {
            return array('error' => 'API Access Key no configurada');
        }

        $base_url = $this->api_url . '/timp/v1/activities/' . $activity_uuid . '/admissions';
        $all_admissions = array();
        $page = 1;

        do {
            $url = add_query_arg(array(
                'date_from' => $date_from,
                'date_to' => $date_to,
                'page' => $page
            ), $base_url);

            $response = wp_remote_get($url, array(
                'headers' => array(
                    'Api-Access-Key' => $api_key,
                    'Accept' => 'application/timp.timp-v1'
                ),
                'timeout' => 15
            ));

            if (is_wp_error($response)) {
                return array('error' => $response->get_error_message());
            }

            $status_code = wp_remote_retrieve_response_code($response);

            if ($status_code !== 200) {
                return array('error' => 'Error al obtener sesiones: ' . $status_code);
            }

            $body = wp_remote_retrieve_body($response);
            $data = json_decode($body, true);

            if (isset($data['collection']) && is_array($data['collection'])) {
                $all_admissions = array_merge($all_admissions, $data['collection']);
            }

            $total_pages = $data['page_data']['total_pages'] ?? 1;
            $page++;
        } while ($page <= $total_pages);

        return $all_admissions;
    }

    // Obtener todas las sesiones del centro (combinando todas las actividades)
    private function get_all_sessions($center_uuid, $start_date, $end_date)
    {
        // Obtener actividades del centro
        $activities = $this->get_center_activities($center_uuid);

        if (isset($activities['error'])) {
            return $activities;
        }

        // TIMP ha respondido: los fallos de conexión abiertos quedan resueltos
        $this->resolve_errors(array('Calendario (web)', 'Prueba de conexión', 'Obtener centros'));

        if (empty($activities) || !is_array($activities)) {
            return array();
        }

        $all_sessions = array();

        // Obtener la hora actual en el mismo formato que la API (timezone Europa)
        $current_time = new DateTime('now', new DateTimeZone('Europe/Madrid'));

        // Para cada actividad, obtener sus admissions
        foreach ($activities as $activity) {
            $admissions = $this->get_activity_admissions($activity['uuid'], $start_date, $end_date);

            // Un fallo en una actividad no tumba el resto, pero lo dejamos registrado: si no,
            // esa actividad desaparece del calendario sin que nadie sepa por qué.
            if (isset($admissions['error'])) {
                $this->log_error(
                    'Sesiones de actividad',
                    $admissions['error'],
                    $admissions['details'] ?? '',
                    array(
                        'actividad' => $activity['name'] ?? $activity['uuid'],
                        'semana' => $start_date . ' / ' . $end_date
                    )
                );
            }

            if (!isset($admissions['error'])) {
                $this->resolve_errors(array('Sesiones de actividad'), array('actividad' => $activity['name'] ?? $activity['uuid']));
            }

            if (!isset($admissions['error']) && is_array($admissions)) {
                // Agregar información de la actividad a cada admission
                foreach ($admissions as $admission) {
                    if (empty($admission['starting_at'])) {
                        continue;
                    }

                    // Filtrar sesiones que ya han comenzado
                    try {
                        $session_start = new DateTime($admission['starting_at']);
                    } catch (Exception $e) {
                        // Fecha ilegible de la API: saltamos esta sesión en vez de romper la respuesta
                        continue;
                    }

                    // Solo incluir sesiones que aún no han comenzado
                    if ($session_start > $current_time) {
                        $session = array(
                            'id' => $admission['activity_uuid'] . '_' . $admission['starting_at'],
                            'name' => $activity['name'],
                            'description' => isset($activity['description']) ? $activity['description'] : '',
                            'starts_at' => $admission['starting_at'],
                            'ends_at' => $admission['ending_at'] ?? null,
                            'professional' => array('name' => $admission['professional_name'] ?? ''),
                            'activity' => array(
                                'name' => $activity['name'],
                                'description' => isset($activity['description']) ? $activity['description'] : ''
                            ),
                            'capacity' => $admission['capacity'] ?? 0,
                            'bookings_count' => $admission['bookings_count'] ?? 0,
                            'status' => 'active'
                        );

                        $all_sessions[] = $session;
                    }
                }
            }
        }

        return $all_sessions;
    }

    // AJAX para obtener eventos
    public function ajax_get_events()
    {
        check_ajax_referer('timp_events_nonce', 'nonce');

        $week_offset = isset($_POST['week_offset']) ? intval(wp_unslash($_POST['week_offset'])) : 0;
        $center_uuid = get_option('timp_center_uuid');

        if (empty($center_uuid)) {
            $this->log_error('Calendario (web)', 'UUID del Centro no configurado');
            wp_send_json_error(array(
                'message' => 'UUID del Centro no configurado'
            ));
        }

        // Calcular fechas de la semana
        $start_date = date('Y-m-d', strtotime("monday this week +{$week_offset} weeks"));
        $end_date = date('Y-m-d', strtotime("sunday this week +{$week_offset} weeks"));

        $cache_key = 'timp_events_' . md5($center_uuid . $start_date . $end_date);
        $sessions = get_transient($cache_key);

        if ($sessions === false) {
            $sessions = $this->get_all_sessions($center_uuid, $start_date, $end_date);

            // Solo cacheamos resultados válidos: un fallo puntual de TIMP no debe
            // quedar "pegado" durante el TTL completo.
            if (!isset($sessions['error'])) {
                set_transient($cache_key, $sessions, 5 * MINUTE_IN_SECONDS);
            }
        }

        if (isset($sessions['error'])) {
            $error_response = array(
                'message' => $sessions['error']
            );

            // Agregar detalles adicionales si existen
            if (isset($sessions['details'])) {
                $error_response['details'] = $sessions['details'];
            }

            $this->log_error(
                'Calendario (web)',
                $sessions['error'],
                $sessions['details'] ?? '',
                array('semana' => $start_date . ' / ' . $end_date)
            );
            wp_send_json_error($error_response);
        }

        wp_send_json_success(array(
            'events' => $sessions,
            'start_date' => $start_date,
            'end_date' => $end_date,
            'debug' => array(
                'center_uuid' => $center_uuid,
                'events_count' => count($sessions)
            )
        ));
    }

    // Renderizar shortcode
    public function render_events_shortcode($atts)
    {
        $atts = shortcode_atts(array(
            'limit' => 100
        ), $atts);

        ob_start();
    ?>
        <div class="timp-events-container" data-limit="<?php echo esc_attr($atts['limit']); ?>">
            <div class="timp-events-header">
                <button class="timp-nav-btn et_pb_button et_pb_bg_layout_light" id="timp-prev-week">&larr; Semana Anterior</button>
                <h2 class="timp-week-title">
                    <span id="timp-current-week">Esta semana</span>
                    <br>
                    <span id="timp-date-range" class="timp-date-range"></span>
                </h2>
                <button class="timp-nav-btn et_pb_button et_pb_bg_layout_light" id="timp-next-week">Semana Siguiente &rarr;</button>
            </div>

            <div class="timp-day-selector"></div>

            <div class="timp-events-loading" style="display: none;">
                <div class="timp-spinner"></div>
                <p>Cargando eventos...</p>
            </div>

            <div class="timp-events-error" style="display: none;">
                <p class="error-message"></p>
            </div>

            <div class="timp-events-list"></div>
        </div>
<?php
        return ob_get_clean();
    }
}

// Inicializar el plugin
new TIMP_Events_Plugin();

// Activación del plugin
register_activation_hook(__FILE__, 'timp_events_activate');
function timp_events_activate()
{
    // Crear directorio para assets si no existe
    $upload_dir = wp_upload_dir();
    $timp_dir = $upload_dir['basedir'] . '/timp-events';
    if (!file_exists($timp_dir)) {
        wp_mkdir_p($timp_dir);
    }
}

// Desactivación del plugin
register_deactivation_hook(__FILE__, 'timp_events_deactivate');
function timp_events_deactivate()
{
    // Los transients de caché (timp_events_*) expiran solos a los 5 minutos,
    // no requieren limpieza explícita al desactivar.
}
