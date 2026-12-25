<?php
    error_reporting(E_ALL & ~E_WARNING & ~E_DEPRECATED & ~E_NOTICE);
    ini_set('display_errors', '0');

    if (!isset($_GET["path"])) {
        include("no_path.html");
        die();
    }


    // Resolve the download root, mirroring the previous localhost handling.
    $download_root = $_SERVER["DOCUMENT_ROOT"];
    if ($_SERVER["SERVER_NAME"] == "localhost")
        $download_root .= "/download/src";
    $download_root .= "/file_mount";

    // Containment: resolve both the base directory and the requested target and
    // make sure the target stays strictly inside file_mount. realpath() collapses
    // "../" and resolves symlinks, so traversal outside the mount yields a path
    // that fails the prefix check below (or realpath() returns false).
    $base_real = realpath($download_root);
    $target_real = ($base_real === false) ? false : realpath($download_root . "/" . $_GET["path"]);

    if ($base_real === false
        || $target_real === false
        || strpos($target_real, $base_real . DIRECTORY_SEPARATOR) !== 0
        || !is_file($target_real)) {
        header($_SERVER["SERVER_PROTOCOL"] . " 404 Not Found");
        die("Error: File not found.");
    }

    // Path relative to file_mount (leading slash kept for backwards compatibility
    // with the meeting service). Derived from the validated path, not user input.
    $relative_path = substr($target_real, strlen($base_real));
    $filename = basename($target_real);


    header($_SERVER["SERVER_PROTOCOL"] . " 200 OK");
    header("Cache-Control: public"); // needed for internet explorer

    function getContentType($filename) {
        $finfo = new finfo(FILEINFO_MIME);
        return $finfo->file($filename);
    }
    $content_type = getContentType($target_real);

    // Types a browser would render as a page (and run scripts in) on this domain are downloaded instead of shown.
    // Files come from organisers (uploads in the Manager, SFTP), so their content can't be trusted.
    $mime = strtolower(trim(explode(";", $content_type)[0]));
    $active_types = ["text/html", "application/xhtml+xml", "image/svg+xml", "text/xml", "application/xml",
        "text/javascript", "application/javascript", "application/x-httpd-php", "text/x-php"];
    if (in_array($mime, $active_types, true)) {
        $content_type = "application/octet-stream";
        $safe_filename = preg_replace('/[^A-Za-z0-9._-]/', '_', $filename);
        header('Content-Disposition: attachment; filename="' . $safe_filename . '"');
    }
    header("Content-Type: " . $content_type);
    header("X-Content-Type-Options: nosniff");

    //header("Content-Type: application/octet-stream");
    header("Content-Transfer-Encoding: Binary");
    header("Content-Length:".filesize($target_real));
    //header("Content-Disposition: attachment; filename=".$filename); forces browser to download
    apache_setenv('no-gzip', '1'); // compressing would drop Content-Length, and the browser would wait for the counter
    ignore_user_abort(true); // count downloads that are cancelled too
    readfile($target_real);
    while (ob_get_level() > 0) ob_end_flush();
    flush();

    // Inform meeting service to update the download counter. This comes after the file, so nobody waits for the counter if
    // the service is slow. Content-Length tells the browser that the file is complete.

    $API_URL = getenv("SR_MEETING_URL");
    $API_KEY = getenv("SR_SERVICE_KEY");
    if ($API_URL) {
        $ch = curl_init();

        curl_setopt($ch, CURLOPT_URL, $API_URL."/file/increment");
        curl_setopt($ch, CURLOPT_POST, 1);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $relative_path);
        curl_setopt($ch, CURLOPT_TIMEOUT, 3); //timeout in seconds

        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'User-Agent: SwimResults',
            'Content-Type: text/plain',
            'X-Swimresults-Service: '.$API_KEY
        ]);

        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);

        $content = curl_exec($ch);
    }
    die();
