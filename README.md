# DownloadPage
php server to download files

`download.swimresults.de/<path>` serves `file_mount/<path>` (the shared files volume) through `src/index.php` and
tells meeting-service about the download (`POST file/increment` with the path, service key). Files land in the volume
via SFTP, import-service and organiser uploads in the ManagerApplication.

## Internal file store

Organiser uploads are checked by meeting-service and stored here, so this is the only web/API service that needs
the files volume (meeting-service stays stateless and can run on any host):

| Request | |
|---|---|
| `PUT /_internal/files.php?path=/uploads/<meet_id>/<file id>/<name>` | body = the file, `Content-Length` required, ≤ 50 MB, allowed types only → `201` |
| `DELETE /_internal/files.php?dir=/uploads/<meet_id>/<file id>[&keep=<name>]` | delete the record's files except `keep` → `204` |

Both need `X-Swimresults-Service` with one of `SR_UPLOAD_KEYS` (comma-separated; default `SR_SERVICE_KEY`) and only
write inside `file_mount/uploads/`. The container makes that directory writable for Apache on start
(`docker/start.sh`); everything else in the volume stays as other services wrote it.

Local runs: requests with `Host: localhost` look for files in `/download/src/file_mount` (old local setup); use another
host name, e.g. `curl -H 'Host: download.test' localhost:<port>/<path>`.

- `file_mount` itself is not reachable over HTTP (`apache2.conf`), so every download goes through `index.php`.
- Files a browser would render as a page (HTML, SVG, XML, scripts) are sent as downloads
  (`Content-Disposition: attachment`), never shown on this domain; all responses carry `X-Content-Type-Options: nosniff`.
