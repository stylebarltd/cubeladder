<?php
declare(strict_types=1);

namespace App\Service;

use Cake\Core\Configure;
use RuntimeException;

/**
 * Game-server logs pushed to the ladder (since 2027-01-01, first for FTB
 * Brasil): the server's admin runs a small collector next to the game server
 * that sends each log in pieces, so nobody gets a login to their machine.
 *
 *   PUT /upload/<server>/<filename>/<offset>-<end>.part
 *   Authorization: Bearer <token>        one token per server
 *   X-Chunk-SHA256: <sha256 of the body>
 *
 * <offset> and <end> are byte positions in the log, 16 digits each; the body
 * is exactly those bytes and ends with a line break. The same format as the
 * collector script that went around among the server admins.
 *
 * The pieces are joined into tmp/uploads/<server>/<filename>; the import
 * (fetch_upload_logs.sh) reads that file like a fetched one. A piece may be
 * sent again and may overlap what is there (a collector that restarts begins
 * at 0): bytes we have are compared, new bytes are appended. A piece that
 * starts behind the end of what we have is refused with the size we have.
 *
 * Tokens: `Ladder.upload` in config/app_local.php, server key => SHA-256 of
 * the token (the token itself is only with the server's admin). The raw logs
 * hold players' IPs and go after 30 days like all raw logs (CleanUp).
 */
class LogUpload
{
    /** Most bytes of one piece (the collector sends 256 KB). */
    public const MAX_CHUNK = 1048576;

    /** Most bytes of one log. */
    public const MAX_FILE = 268435456;

    /** Most bytes of all logs one server may have here (CleanUp frees them after 30 days). */
    public const MAX_SERVER = 1073741824;

    public const SERVER = '/^[a-z0-9][a-z0-9-]{1,39}$/';
    public const FILENAME = '/^serverlog_[A-Za-z0-9_.#-]{1,100}\.txt$/';
    public const CHUNK = '/^(\d{16})-(\d{16})\.part$/';

    public static function dir(): string
    {
        return TMP . 'uploads' . DS;
    }

    /** Is this the token of that server? */
    public static function allowed(string $server, string $token): bool
    {
        $hash = Configure::read('Ladder.upload.' . $server);

        return is_string($hash) && strlen($hash) === 64 && $token !== ''
            && isset(Configure::read('Ladder.servers')[$server])
            && hash_equals(strtolower($hash), hash('sha256', $token));
    }

    /**
     * Take one piece.
     *
     * @return array{status:int, size:int, message:string} status 201 new bytes stored, 200 we had them all,
     *   400 wrong request, 409 does not fit what we have, 413 too big
     */
    public static function store(string $server, string $filename, string $chunk, string $body, string $sha256): array
    {
        $no = fn(int $status, string $message, int $size = 0) => ['status' => $status, 'size' => $size, 'message' => $message];
        if (!preg_match(self::SERVER, $server) || !preg_match(self::FILENAME, $filename) || !preg_match(self::CHUNK, $chunk, $m)) {
            return $no(400, 'Wrong server, file name or piece name.');
        }
        [$offset, $end] = [(int)$m[1], (int)$m[2]];
        $length = strlen($body);
        if ($length === 0 || $end - $offset !== $length) {
            return $no(400, 'The piece name says ' . ($end - $offset) . ' bytes, the body has ' . $length . '.');
        }
        if ($length > self::MAX_CHUNK || $end > self::MAX_FILE) {
            return $no(413, 'A piece may have ' . self::MAX_CHUNK . ' bytes, a log ' . self::MAX_FILE . '.');
        }
        if (!hash_equals(hash('sha256', $body), strtolower(trim($sha256)))) {
            return $no(400, 'X-Chunk-SHA256 does not match the body.');
        }
        if (!str_ends_with($body, "\n")) {
            return $no(400, 'A piece must end with a line break.');
        }
        $dir = self::dir() . $server;
        if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) {
            throw new RuntimeException('Cannot create the upload folder.');
        }
        $held = 0;
        foreach (glob($dir . DS . 'serverlog_*.txt') ?: [] as $file) {
            $held += (int)filesize($file);
        }
        if ($held + $length > self::MAX_SERVER) {
            return $no(413, 'This server has too many logs here.');
        }
        $fh = fopen($dir . DS . $filename, 'c+b');
        if (!$fh) {
            throw new RuntimeException('Cannot open the log file.');
        }
        try {
            flock($fh, LOCK_EX);
            $size = (int)fstat($fh)['size'];
            if ($offset > $size) {
                return $no(409, 'This piece starts at ' . $offset . ', we have ' . $size . ' bytes: send from there.', $size);
            }
            // what we have of it already must be the same bytes
            $known = min($length, $size - $offset);
            if ($known > 0) {
                fseek($fh, $offset);
                if (stream_get_contents($fh, $known) !== substr($body, 0, $known)) {
                    return $no(409, 'These bytes differ from the ones we have for this log.', $size);
                }
            }
            if ($known === $length) {
                return ['status' => 200, 'size' => $size, 'message' => 'We had this piece.'];
            }
            fseek($fh, $size);
            $rest = substr($body, $known);
            if (fwrite($fh, $rest) !== strlen($rest)) {
                ftruncate($fh, $size);
                throw new RuntimeException('Could not write the piece (disk full?).');
            }
            fflush($fh);

            return ['status' => 201, 'size' => $end, 'message' => 'Stored.'];
        } finally {
            flock($fh, LOCK_UN);
            fclose($fh);
        }
    }
}
