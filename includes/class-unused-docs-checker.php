<?php
if (!defined('ABSPATH')) exit;

class UDC_Plugin
{

        public static function init()
        {
                add_action('admin_menu', [__CLASS__, 'register_admin_page']);
                add_action('wp_ajax_udc_delete_file', [__CLASS__, 'ajax_delete_file']);
                add_action('wp_ajax_udc_restore_file', [__CLASS__, 'ajax_restore_file']);
                add_action('wp_ajax_udc_clear_backup', [__CLASS__, 'ajax_clear_backup']);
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
        public static function admin_page_callback()
        {

                $deleted_attachments = get_posts([
                        'post_type'  => 'attachment',
                        'meta_key'   => '_udc_deleted',
                        'meta_value' => true,
                        'numberposts' => -1,
                ]);


                echo '<pre>';

                foreach ($deleted_attachments as $a) {
                        $id = (int)$a->ID;
                        $backup_file = get_post_meta($id, '_udc_backup_path', true);
                        $deleted_file = get_post_meta($id, '_udc_deleted_path', true);
                        $deleted_status = get_post_meta($id, '_udc_deleted', true);
                        echo 'ID: ' . $id . '; \n Deleted path: ' . $deleted_file . PHP_EOL . '\n Backup path: ' . $backup_file . PHP_EOL . '\n Deleted status: ' . $deleted_status . PHP_EOL;
                }

                echo '</pre>';



                echo '<div class="wrap"><h1>Неиспользуемые вложения</h1>';
                echo '<p>Файлы, которые не встречаются ни на страницах сайта, ни в шаблонах темы.</p>';
                echo '<p>
                        <a href="' . esc_url(add_query_arg('scan', '1')) . '" class="button button-primary">Запустить проверку</a>
                        <button class="button button-secondary backup-clear">Очистить резервные копии</button>
                </p>';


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
                                // Очистка резервных копий
                                if (e.target.classList.contains('backup-clear')) {
                                        const btn = e.target;
                                        if (confirm('Удалить все резервные копии?')) {
                                                btn.disabled = true;
                                                btn.textContent = 'Удаляю...';
                                                fetch(ajaxurl, {
                                                                method: 'POST',
                                                                headers: {
                                                                        'Content-Type': 'application/x-www-form-urlencoded'
                                                                },
                                                                body: new URLSearchParams({
                                                                        action: 'udc_clear_backup'
                                                                })
                                                        })
                                                        .then(r => r.json())
                                                        .then(res => {
                                                                alert(res.data);
                                                                console.log(res);

                                                                btn.disabled = false;
                                                                btn.textContent = 'Очистить резервные копии';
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

                // Нормализуем путь для кроссплатформенности
                $file_path = wp_normalize_path($file_path);

                // создаём директорию для бэкапов по ID
                $backup_dir = wp_normalize_path(self::backup_dir() . '/' . $id);
                if (!file_exists($backup_dir)) wp_mkdir_p($backup_dir);

                // копируем файл в бэкап
                $backup_file = $backup_dir . '/' . basename($file_path);
                if (!copy($file_path, $backup_file)) wp_send_json_error('Не удалось создать резервную копию.');

                // переименовываем оригинал, чтобы закрыть доступ
                $deleted_file_path = $file_path . '.deleted';
                if (!rename($file_path, $deleted_file_path)) wp_send_json_error('Не удалось скрыть файл.');

                // сохраняем пути в мета (уже нормализованные)
                update_post_meta($id, '_udc_backup_path', $backup_file);
                update_post_meta($id, '_udc_deleted_path', $deleted_file_path);

                // меняем статус на кастомный
                wp_update_post([
                        'ID' => $id,
                        'post_status' => 'udc-deleted'
                ]);
                update_post_meta($id, '_udc_deleted', true);

                wp_send_json_success('Файл удалён. Резервная копия создана.');
        }

        /** AJAX восстановление */
        public static function ajax_restore_file()
        {
                if (!current_user_can('delete_posts')) wp_send_json_error('Недостаточно прав.');
                $id = intval($_POST['id']);
                if (!$id) wp_send_json_error('Некорректный ID.');

                $backup_file = wp_normalize_path(get_post_meta($id, '_udc_backup_path', true));
                $deleted_file = wp_normalize_path(get_post_meta($id, '_udc_deleted_path', true));

                if (!$backup_file || !$deleted_file) wp_send_json_error('Резервная копия не найдена.');

                $original_path = str_replace('.deleted', '', $deleted_file);

                // создаём директорию, если вдруг удалена
                if (!file_exists(dirname($original_path))) wp_mkdir_p(dirname($original_path));

                // восстанавливаем файл
                if (!rename($deleted_file, $original_path)) {
                        wp_send_json_error('Не удалось восстановить файл: ' . $deleted_file . ' -> ' . $original_path);
                }

                // восстанавливаем мета и статус
                wp_update_post([
                        'ID' => $id,
                        'post_status' => 'inherit'
                ]);

                delete_post_meta($id, '_udc_deleted');
                delete_post_meta($id, '_udc_backup_path');
                delete_post_meta($id, '_udc_deleted_path');

                wp_send_json_success('Файл восстановлен.');
        }

        /** AJAX очистка резервных копий */
        public static function ajax_clear_backup()
        {
                $backup_dir = self::backup_dir();

                // Удаляем физические резервные копии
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

                        @rmdir($backup_dir);
                }

                // Удаляем только те attachment, у которых реально остались .deleted-файлы
                $deleted_attachments = get_posts([
                        'post_type'  => 'attachment',
                        'meta_key'   => '_udc_deleted',
                        'meta_value' => true,
                        'numberposts' => -1,
                ]);

                foreach ($deleted_attachments as $attachment) {
                        $id = $attachment->ID;
                        $deleted_path = get_post_meta($id, '_udc_deleted_path', true);

                        if ($deleted_path && file_exists($deleted_path)) {
                                @unlink($deleted_path); // удаляем физический файл
                                delete_post_meta($id, '_udc_deleted_path');
                                delete_post_meta($id, '_udc_backup_path');

                                // Удаляем attachment из БД
                                wp_delete_attachment($id, true);
                        } else {
                                // если файла уже нет — чистим статус
                                wp_update_post([
                                        'ID' => $id,
                                        'post_status' => 'inherit'
                                ]);
                                delete_post_meta($id, '_udc_deleted_path');
                                delete_post_meta($id, '_udc_backup_path');
                        }
                }

                wp_send_json_success('Резервные копии успешно очищены.');
        }

        /** Получение неиспользуемых вложений */
        public static function get_unused_attachments()
        {
                global $wpdb;

                $all_links = self::collect_site_file_links(); // предполагаем, что возвращает массив ссылок

                // Берём все attachment записи (чтобы не пропустить странные случаи с дубликатами/статусами)
                $attachments = $wpdb->get_results(
                        "SELECT ID, guid, post_title
                        FROM {$wpdb->posts}
                        WHERE post_type = 'attachment'"
                );

                // Фильтруем по post_status, по мета и по .deleted сразу в PHP — так надёжнее
                $attachments = array_filter($attachments, function ($a) {
                        // уверенно получаем статус и meta
                        $status = get_post_status($a->ID);
                        if ($status === 'udc-deleted') {
                                return false;
                        }

                        // если мы при удалении создаём мета _udc_deleted_path — тоже исключаем
                        if (get_post_meta($a->ID, '_udc_deleted_path', true)) {
                                return false;
                        }

                        // если guid указывает на .deleted (например мы переименовали файл в file.jpg.deleted) — исключаем
                        if (substr($a->guid, -8) === '.deleted') {
                                return false;
                        }

                        return true;
                });

                // переиндексируем
                $attachments = array_values($attachments);

                $unused = [];
                $seen_basenames = [];

                foreach ($attachments as $a) {
                        $id = (int)$a->ID;
                        $basename = basename($a->guid);

                        // убираем дубликаты по basename (если нужно считать файл уникальным по имени)
                        if (isset($seen_basenames[$basename])) {
                                continue;
                        }
                        $seen_basenames[$basename] = true;

                        $found = false;
                        foreach ($all_links as $link) {
                                // нормализуем ссылку — убираем query string, т.о. учтём ?ver=123
                                $link_no_qs = preg_replace('/\?.*$/', '', $link);
                                if (stripos($link_no_qs, $basename) !== false) {
                                        $found = true;
                                        break;
                                }
                        }

                        if (!$found) {
                                $file_path = get_attached_file($id);
                                $size = ($file_path && file_exists($file_path)) ? size_format(filesize($file_path)) : '—';
                                $unused[] = [
                                        'id'    => $id,
                                        'title' => $a->post_title,
                                        'url'   => $a->guid,
                                        'size'  => $size,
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
                $upload_dir = wp_get_upload_dir();
                $dir = $upload_dir['basedir'] . '/udc-backup';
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
