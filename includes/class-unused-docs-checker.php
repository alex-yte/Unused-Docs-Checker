<?php
if (!defined('ABSPATH')) exit;

class UDC_Plugin
{

        public static function init()
        {
                add_action('admin_menu', [__CLASS__, 'register_admin_page']);
                add_action('wp_ajax_udc_delete_file', [__CLASS__, 'ajax_delete_file']);
                add_action('wp_ajax_udc_restore_file', [__CLASS__, 'ajax_restore_file']);
        }

        /** Регистрация страницы админки */
        public static function register_admin_page()
        {
                add_menu_page(
                        'Unused Docs',
                        'Unused Docs',
                        'manage_options',
                        'unused-docs',
                        [__CLASS__, 'admin_page_callback'],
                        'dashicons-media-document',
                        81
                );
                add_submenu_page(
                        'unused-docs',                     // родительский slug
                        'Deleted Files',                   // заголовок страницы
                        'Deleted Files',                   // название в меню
                        'manage_options',                  // права
                        'udc-deleted-files',               // slug подстраницы
                        [__CLASS__, 'deleted_files_page']  // callback функция
                );
        }

        /** Вывод админки */
        public static function admin_page_callback2()
        {
                echo '<div class="wrap"><h1>Неиспользуемые вложения</h1>';
                echo '<p>Файлы, которые не встречаются ни на страницах сайта, ни в шаблонах темы.</p>';
                echo '<p>
                        <a href="' . esc_url(add_query_arg('scan', '1')) . '" class="button button-primary">Запустить проверку</a>
                        <a href="' . esc_url(add_query_arg('clear_backup', '1')) . '" class="button button-secondary" onclick="return confirm(\'Удалить все резервные копии?\')">Очистить резервные копии</a>
                </p>';

                // Очистка резервных копий
                if (isset($_GET['clear_backup'])) {
                        $backup_dir = self::backup_dir();
                        $files = glob($backup_dir . '/*');
                        foreach ($files as $f) if (is_file($f)) @unlink($f);
                        echo '<p><strong>Резервные копии удалены.</strong></p>';
                }

                // Проверка на неиспользуемые файлы
                if (isset($_GET['scan'])) {
                        $files = self::get_unused_attachments();
                        if (!$files) {
                                echo '<p><strong>Кажется, всё чисто.</strong></p>';
                        } else {
                                $total_size = self::calculate_total_size($files);
                                echo '<table class="widefat striped">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Название</th>
                            <th>Ссылка</th>
                            <th>Размер</th>
                            <th>Действие</th>
                        </tr>
                    </thead>
                    <tbody>';
                                foreach ($files as $f) {
                                        $backup_file = self::backup_dir() . '/' . basename($f['url']);
                                        $restore_btn = file_exists($backup_file)
                                                ? '<button class="button restore-doc" data-file="' . esc_attr(basename($f['url'])) . '">Восстановить</button>'
                                                : '';
                                        echo '<tr id="file-' . esc_attr($f['id']) . '">
                        <td>' . esc_html($f['id']) . '</td>
                        <td>' . esc_html($f['title']) . '</td>
                        <td><a href="' . esc_url($f['url']) . '" target="_blank">' . esc_html(basename($f['url'])) . '</a></td>
                        <td>' . esc_html($f['size']) . '</td>
                        <td>
                            <a class="button button-secondary" href="' . esc_url($f['url']) . '" download="' . esc_attr($f['title']) . '">Скачать</a>
                            <button class="button delete-doc" data-id="' . esc_attr($f['id']) . '">Удалить</button>
                            ' . $restore_btn . '
                        </td>
                    </tr>';
                                }
                                echo '</tbody>
                    <tfoot>
                        <tr><th></th><th></th><th></th><th><strong>' . esc_html($total_size) . '</strong></th><th></th></tr>
                    </tfoot>
                </table>';
                        }
                }

                self::admin_scripts();
                echo '</div>';
        }

        /** Вывод админки */
        public static function admin_page_callback()
        {
                echo '<div class="wrap"><h1>Неиспользуемые вложения</h1>';
                echo '<p>Файлы, которые не встречаются ни на страницах сайта, ни в шаблонах темы.</p>';
                echo '<p>
                        <a href="' . esc_url(add_query_arg('scan', '1')) . '" class="button button-primary">Запустить проверку</a>
                        <a href="' . esc_url(add_query_arg('clear_backup', '1')) . '" class="button button-secondary" onclick="return confirm(\'Удалить все резервные копии?\')">Очистить резервные копии</a>
                </p>';

                // Очистка резервных копий
                if (isset($_GET['clear_backup'])) {
                        $backup_dir = self::backup_dir();
                        if (file_exists($backup_dir)) {
                                $rii = new RecursiveIteratorIterator(
                                        new RecursiveDirectoryIterator($backup_dir, RecursiveDirectoryIterator::SKIP_DOTS),
                                        RecursiveIteratorIterator::CHILD_FIRST
                                );
                                foreach ($rii as $file) {
                                        if ($file->isDir()) {
                                                @rmdir($file->getPathname());
                                        } else {
                                                @unlink($file->getPathname());
                                        }
                                }
                        }
                        echo '<p><strong>Резервные копии удалены.</strong></p>';
                }

                // Проверка на неиспользуемые файлы
                if (isset($_GET['scan'])) {
                        $files = self::get_unused_attachments();
                        if (!$files) {
                                echo '<p><strong>Кажется, всё чисто.</strong></p>';
                        } else {
                                $total_size = self::calculate_total_size($files);
                                echo '<table class="widefat striped">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Название</th>
                        <th>Ссылка</th>
                        <th>Размер</th>
                        <th>Действие</th>
                    </tr>
                </thead>
                <tbody>';
                                foreach ($files as $f) {
                                        $backup_file = self::backup_dir() . '/' . $f['id'] . '/' . basename($f['url']);
                                        $restore_btn = file_exists($backup_file)
                                                ? '<button class="button restore-doc" data-id="' . esc_attr($f['id']) . '">Восстановить</button>'
                                                : '';
                                        echo '<tr id="file-' . esc_attr($f['id']) . '">
                    <td>' . esc_html($f['id']) . '</td>
                    <td>' . esc_html($f['title']) . '</td>
                    <td><a href="' . esc_url($f['url']) . '" target="_blank">' . esc_html(basename($f['url'])) . '</a></td>
                    <td>' . esc_html($f['size']) . '</td>
                    <td>
                        <a class="button button-secondary" href="' . esc_url($f['url']) . '" download="' . esc_attr($f['title']) . '">Скачать</a>
                        <button class="button delete-doc" data-id="' . esc_attr($f['id']) . '">Удалить</button>
                        ' . $restore_btn . '
                    </td>
                </tr>';
                                }
                                echo '</tbody>
                <tfoot>
                    <tr><th></th><th></th><th></th><th><strong>' . esc_html($total_size) . '</strong></th><th></th></tr>
                </tfoot>
            </table>';
                        }
                }

                self::admin_scripts();
                echo '</div>';
        }


        /** JS для удаления и восстановления */
        private static function admin_scripts()
        {
                ?>
                <script>
                        document.addEventListener('click', e => {

                                // Удаление файла
                                if (e.target.classList.contains('delete-doc')) {
                                        const btn = e.target;
                                        const id = btn.dataset.id;
                                        if (confirm('Удалить файл ID ' + id + '?')) {
                                                btn.disabled = true;
                                                btn.textContent = 'Удаляю...';
                                                fetch(ajaxurl, {
                                                                method: 'POST',
                                                                headers: {
                                                                        'Content-Type': 'application/x-www-form-urlencoded'
                                                                },
                                                                body: new URLSearchParams({
                                                                        action: 'udc_delete_file',
                                                                        id
                                                                })
                                                        })
                                                        .then(r => r.json())
                                                        .then(res => {
                                                                if (res.success) document.querySelector('#file-' + id).remove();
                                                                else {
                                                                        alert('Ошибка: ' + res.data);
                                                                        btn.disabled = false;
                                                                        btn.textContent = 'Удалить';
                                                                }
                                                        });
                                        }
                                }

                                // Восстановление файла
                                if (e.target.classList.contains('restore-doc')) {
                                        const btn = e.target;
                                        const attachmentId = btn.dataset.id; // тут именно ID
                                        if (confirm('Восстановить файл ID ' + attachmentId + '?')) {
                                                btn.disabled = true;
                                                btn.textContent = 'Восстанавливаю...';
                                                fetch(ajaxurl, {
                                                                method: 'POST',
                                                                headers: {
                                                                        'Content-Type': 'application/x-www-form-urlencoded'
                                                                },
                                                                body: new URLSearchParams({
                                                                        action: 'udc_restore_file',
                                                                        id: attachmentId
                                                                })
                                                        })
                                                        .then(r => r.json())
                                                        .then(res => {
                                                                alert(res.data);
                                                                btn.disabled = false;
                                                                btn.textContent = 'Восстановить';
                                                        });
                                        }
                                }
                        });
                </script>
                <?php
        }

        /** AJAX удаление */
        public static function ajax_delete_file()
        {
                if (!current_user_can('delete_posts')) wp_send_json_error('Недостаточно прав.');
                $id = intval($_POST['id']);
                if (!$id) wp_send_json_error('Некорректный ID.');

                $file_path = get_attached_file($id);
                if (!$file_path || !file_exists($file_path)) wp_send_json_error('Файл не найден.');

                // создаём директорию для бэкапов по ID
                $backup_dir = self::backup_dir() . '/' . $id;
                if (!file_exists($backup_dir)) wp_mkdir_p($backup_dir);

                // копируем файл в бэкап
                $backup_file = $backup_dir . '/' . basename($file_path);
                if (!copy($file_path, $backup_file)) wp_send_json_error('Не удалось создать резервную копию.');

                // переименовываем оригинал, чтобы закрыть доступ
                $deleted_file_path = $file_path . '.deleted';
                if (!rename($file_path, $deleted_file_path)) wp_send_json_error('Не удалось скрыть файл.');

                // сохраняем пути в мета
                update_post_meta($id, '_udc_backup_path', $backup_file);
                update_post_meta($id, '_udc_deleted_path', $deleted_file_path);

                // меняем статус на кастомный
                wp_update_post([
                        'ID' => $id,
                        'post_status' => 'udc-deleted'
                ]);

                wp_send_json_success('Файл удалён. Резервная копия создана.');
        }

        /** AJAX восстановление */
        public static function ajax_restore_file()
        {
                if (!current_user_can('delete_posts')) wp_send_json_error('Недостаточно прав.');
                $id = intval($_POST['id']);
                if (!$id) wp_send_json_error('Некорректный ID.');

                $backup_file = get_post_meta($id, '_udc_backup_path', true);
                $deleted_file = get_post_meta($id, '_udc_deleted_path', true);

                if (!$backup_file || !$deleted_file) wp_send_json_error('Резервная копия не найдена.');

                // $original_path = str_replace('.deleted', '', $deleted_file);
                // $path = strstr($original_path, '/wp-content');
                // $path2 = strstr($deleted_file, '/wp-content');
                // $original_path = home_url() . $path;
                // $deleted_file = home_url() . $path2;

                $original_path = str_replace('.deleted', '', $deleted_file);
                $path = strstr($original_path, '/wp-content');
                $path2 = strstr($deleted_file, '/wp-content');

                $original_path = ABSPATH . ltrim($path, '/'); // путь на сервере
                $deleted_file = ABSPATH . ltrim($path2, '/'); // путь на сервере




                // создаём директорию на случай её отсутствия
                if (!file_exists(dirname($original_path))) wp_mkdir_p(dirname($original_path));

                // возвращаем файл на место
                if (!rename($deleted_file, $original_path)) {
                        wp_send_json_error('Не удалось восстановить файл: ' . $deleted_file . ' -> ' . $original_path);
                }

                // меняем статус обратно на обычный
                wp_update_post([
                        'ID' => $id,
                        'post_status' => 'inherit'
                ]);

                // очищаем мета
                delete_post_meta($id, '_udc_backup_path');
                delete_post_meta($id, '_udc_deleted_path');

                wp_send_json_success('Файл восстановлен.');
        }




        /** Получение неиспользуемых вложений */
        public static function get_unused_attachments()
        {
                global $wpdb;
                $all_links = self::collect_site_file_links();
                $attachments = $wpdb->get_results("SELECT ID,guid,post_title FROM {$wpdb->posts} WHERE post_type='attachment'");
                $unused = [];

                foreach ($attachments as $a) {
                        $id = (int)$a->ID;
                        $basename = basename($a->guid);
                        $found = false;
                        foreach ($all_links as $link) {
                                if (stripos($link, $basename) !== false) {
                                        $found = true;
                                        break;
                                }
                        }
                        if (!$found) {
                                $file_path = get_attached_file($id);
                                $size = ($file_path && file_exists($file_path)) ? size_format(filesize($file_path)) : '—';
                                $unused[] = [
                                        'id' => $id,
                                        'title' => $a->post_title,
                                        'url' => $a->guid,
                                        'size' => $size
                                ];
                        }
                }
                return $unused;
        }

        /** Сбор ссылок с сайта (посты + шаблоны) */
        private static function collect_site_file_links()
        {
                $file_links = [];
                $upload_dir = wp_get_upload_dir();
                $baseurl = rtrim($upload_dir['baseurl'], '/');

                $patterns = [
                        '/(?:https?:\/\/[^\s"\'<>]+\.(jpg|jpeg|png|gif|svg|pdf|docx?|xlsx?|zip|rar))/i',
                        '/(?:\/wp-content\/uploads[^\s"\'<>]+\.(jpg|jpeg|png|gif|svg|pdf|docx?|xlsx?|zip|rar))/i',
                        '/(?:\.\.\/[^\s"\'<>]+\.(jpg|jpeg|png|gif|svg|pdf|docx?|xlsx?|zip|rar))/i'
                ];

                $posts = get_posts([
                        'post_type' => 'any',
                        'post_status' => 'publish',
                        'posts_per_page' => -1,
                        'fields' => 'ids'
                ]);
                foreach ($posts as $post_id) {
                        $content = get_post_field('post_content', $post_id);
                        foreach ($patterns as $pattern) {
                                preg_match_all($pattern, $content, $matches);
                                if (!empty($matches[0])) {
                                        foreach ($matches[0] as $url) $file_links[] = self::normalize_url($url, $baseurl);
                                }
                        }
                }

                $dirs = [get_stylesheet_directory()];
                if (get_template_directory() !== get_stylesheet_directory()) $dirs[] = get_template_directory();

                foreach ($dirs as $dir) {
                        if (!is_dir($dir)) continue;
                        $rii = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir));
                        foreach ($rii as $file) {
                                if ($file->isFile() && preg_match('/\.(php|html|twig|css|js)$/i', $file->getFilename())) {
                                        $content = @file_get_contents($file->getPathname());
                                        foreach ($patterns as $pattern) {
                                                preg_match_all($pattern, $content, $matches);
                                                if (!empty($matches[0])) foreach ($matches[0] as $url) $file_links[] = self::normalize_url($url, $baseurl);
                                        }
                                }
                        }
                }
                return array_unique($file_links);
        }

        /** Приведение ссылок к абсолютным */
        private static function normalize_url($url, $baseurl)
        {
                $url = trim($url);
                if (strpos($url, 'http://') === 0 || strpos($url, 'https://') === 0) return $url;
                $url = preg_replace('#^\.\./#', '', $url);
                if (strpos($url, '/wp-content/') === 0) return $baseurl . $url;
                return $baseurl . '/' . ltrim($url, '/');
        }

        /** Суммарный размер */
        private static function calculate_total_size($files)
        {
                $total = 0;
                foreach ($files as $file) {
                        $path = get_attached_file($file['id']);
                        if ($path && file_exists($path)) $total += filesize($path);
                }
                return size_format($total);
        }

        /** Директория для резервных копий */
        private static function backup_dir()
        {
                $dir = WP_CONTENT_DIR . '/uploads/udc-backup';
                if (!file_exists($dir)) wp_mkdir_p($dir);
                return $dir;
        }

        public static function deleted_files_page()
        {
                echo '<div class="wrap"><h1>Удалённые файлы</h1>';

                $files = self::get_deleted_attachments();

                if (!$files) {
                        echo '<p>Нет удалённых файлов.</p>';
                } else {
                        echo '<table class="widefat striped">
                                <thead>
                                        <tr><th>Файл</th><th>Размер</th><th>Действие</th></tr>
                                </thead>
                                <tbody>';
                        foreach ($files as $file) {
                                $basename = basename($file['url']);
                                echo '<tr>
                                                        <td>' . esc_html($basename) . '</td>
                                                        <td>' . esc_html($file['size']) . '</td>
                                                        <td><button class="button restore-doc" data-id="' . esc_attr($file['id']) . '">Восстановить</button></td>
                                                </tr>';
                        }
                        echo '</tbody>
                        </table>';
                }

                self::admin_scripts(); // скрипт для AJAX восстановления
                echo '</div>';
        }


        /** Получаем удалённые файлы */
        public static function get_deleted_attachments()
        {
                $deleted = get_posts([
                        'post_type' => 'attachment',
                        'post_status' => 'udc-deleted',
                        'meta_key' => '_udc_backup_path',
                        'numberposts' => -1
                ]);

                $files = [];
                foreach ($deleted as $a) {
                        $path = get_attached_file($a->ID);
                        $size = ($path && file_exists($path)) ? size_format(filesize($path)) : '—';
                        $files[] = [
                                'id' => $a->ID,
                                'title' => $a->post_title,
                                'url' => wp_get_attachment_url($a->ID),
                                'size' => $size
                        ];
                }

                return $files;
        }
}

// Инициализация
// UDC_Plugin::init();
