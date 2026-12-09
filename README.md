# DownloadPage
php server to download files

`download.swimresults.de/<path>` serves `file_mount/<path>` (the shared files volume) through `src/index.php` and
tells meeting-service about the download (`POST file/increment` with the path, service key). Files land in the volume
via SFTP, import-service and organiser uploads in the ManagerApplication (meeting-service writes them to
`<meet_id>/uploads/<file id>/<name>`).

- `file_mount` itself is not reachable over HTTP (`apache2.conf`), so every download goes through `index.php`.
- Files a browser would render as a page (HTML, SVG, XML, scripts) are sent as downloads
  (`Content-Disposition: attachment`), never shown on this domain; all responses carry `X-Content-Type-Options: nosniff`.
