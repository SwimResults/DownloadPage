<?php
    // Internal file store for meeting-service: organisers upload files in the ManagerApplication, meeting-service
    // checks them and the permissions and stores them here, so only this service needs the files volume.
    //
    //   PUT    /_internal/files.php?path=/uploads/<meet_id>/<file id>/<name>    body = file, Content-Length required
    //   DELETE /_internal/files.php?dir=/uploads/<meet_id>/<file id>[&keep=<name>]
    //
    // Both need the service key (X-Swimresults-Service). Writes stay inside file_mount/uploads/.
    error_reporting(E_ALL & ~E_WARNING & ~E_DEPRECATED & ~E_NOTICE);
    ini_set('display_errors', '0');
    header('Content-Type: application/json');
    header('Cache-Control: no-store');
    set_time_limit(300);

    const MAX_UPLOAD = 50 * 1024 * 1024;
    // same list as meeting-service (service/file_store.go); nothing a browser or Apache would run or render
    const ALLOWED_EXTENSIONS = ['pdf', 'txt', 'csv', 'doc', 'docx', 'odt', 'rtf', 'xls', 'xlsx', 'ods', 'ppt', 'pptx',
        'odp', 'dsv6', 'dsv7', 'dsv8', 'dsv8z', 'lef', 'lxf', 'zip', 'jpg', 'jpeg', 'png', 'webp', 'gif'];
    const DIR_PATTERN = '#^/uploads/[A-Za-z0-9_-]{1,64}/[0-9a-f]{24}$#';
    // no leading dot (.htaccess), no slashes
    const NAME_PATTERN = '#^[A-Za-z0-9_-][A-Za-z0-9._-]{0,150}$#';

    function fail($status, $message) {
        http_response_code($status);
        echo json_encode(['message' => $message]);
        exit;
    }

    // SR_UPLOAD_KEYS: comma-separated keys allowed to write (e.g. the prod and dev service keys); default SR_SERVICE_KEY
    $keys = array_values(array_filter(array_map('trim', explode(',', getenv('SR_UPLOAD_KEYS') ?: (getenv('SR_SERVICE_KEY') ?: '')))));
    if (count($keys) === 0) fail(503, 'file store is not configured');
    $given = $_SERVER['HTTP_X_SWIMRESULTS_SERVICE'] ?? '';
    $authorized = false;
    foreach ($keys as $key) {
        if ($given !== '' && hash_equals($key, $given)) $authorized = true;
    }
    if (!$authorized) fail(401, 'service key required');

    $root = realpath(__DIR__ . '/../file_mount');
    if ($root === false || !is_dir($root . '/uploads') || !is_writable($root . '/uploads')) {
        fail(503, 'file store is not available (file_mount/uploads missing or not writable)');
    }

    switch ($_SERVER['REQUEST_METHOD']) {
        case 'PUT':
            $path = $_GET['path'] ?? '';
            $dir = dirname($path);
            $name = basename($path);
            if (!preg_match(DIR_PATTERN, $dir) || !preg_match(NAME_PATTERN, $name) || $dir . '/' . $name !== $path) {
                fail(400, 'invalid path');
            }
            if (!in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), ALLOWED_EXTENSIONS, true)) {
                fail(415, 'file type not allowed');
            }
            $length = $_SERVER['CONTENT_LENGTH'] ?? '';
            if ($length === '' || !ctype_digit((string)$length)) fail(411, 'Content-Length required');
            if ((int)$length > MAX_UPLOAD) fail(413, 'file is larger than 50 MB');

            $target_dir = $root . $dir;
            if (!is_dir($target_dir) && !mkdir($target_dir, 0755, true)) fail(500, 'cannot create directory');
            $tmp = tempnam($target_dir, '.upload-');
            if ($tmp === false) fail(500, 'cannot create file');

            $in = fopen('php://input', 'rb');
            $out = fopen($tmp, 'wb');
            $written = ($in && $out) ? stream_copy_to_stream($in, $out, MAX_UPLOAD + 1) : false;
            if ($in) fclose($in);
            if ($out) fclose($out);
            if ($written === false || $written !== (int)$length) {
                unlink($tmp);
                fail(400, 'body does not match Content-Length');
            }
            chmod($tmp, 0644);
            if (!rename($tmp, $target_dir . '/' . $name)) {
                unlink($tmp);
                fail(500, 'cannot store file');
            }
            http_response_code(201);
            echo json_encode(['path' => $path]);
            exit;

        case 'DELETE':
            // removes everything in a record's upload directory except `keep`, and the directory once it's empty
            $dir = $_GET['dir'] ?? '';
            $keep = $_GET['keep'] ?? '';
            if (!preg_match(DIR_PATTERN, $dir) || ($keep !== '' && !preg_match(NAME_PATTERN, $keep))) fail(400, 'invalid dir');
            $target_dir = $root . $dir;
            if (is_dir($target_dir)) {
                foreach (scandir($target_dir) as $entry) {
                    if ($entry === '.' || $entry === '..' || $entry === $keep) continue;
                    if (!unlink($target_dir . '/' . $entry)) fail(500, 'cannot delete ' . $entry);
                }
                if ($keep === '' || !file_exists($target_dir . '/' . $keep)) rmdir($target_dir);
                $meeting_dir = dirname($target_dir);
                if (count(scandir($meeting_dir)) === 2) rmdir($meeting_dir);
            }
            http_response_code(204);
            exit;

        default:
            header('Allow: PUT, DELETE');
            fail(405, 'method not allowed');
    }
