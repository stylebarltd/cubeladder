<?php
declare(strict_types=1);

namespace App\Controller;

use App\Service\LogUpload;
use Cake\Controller\Controller;
use Cake\Log\Log;
use Throwable;

/**
 * PUT /upload/<server>/<filename>/<offset>-<end>.part: a game server pushes
 * its log in pieces (see App\Service\LogUpload). No page, no cookie, no
 * session: its own base controller, answers in JSON.
 */
class UploadController extends Controller
{
    public function chunk(string $server, string $filename, string $chunk)
    {
        $req = $this->request;
        // some hosts hide the Authorization header from PHP
        $auth = $req->getHeaderLine('Authorization') ?: (string)($req->getEnv('REDIRECT_HTTP_AUTHORIZATION') ?: $req->getHeaderLine('X-Upload-Token'));
        $token = preg_match('/^(?:Bearer\s+)?(\S+)$/i', trim($auth), $m) ? $m[1] : '';
        if (!LogUpload::allowed($server, $token)) {
            // the same answer for a wrong token and an unknown server
            return $this->answer(401, 0, 'No valid token for this server.');
        }
        try {
            $r = LogUpload::store($server, $filename, $chunk, (string)$req->getBody(), $req->getHeaderLine('X-Chunk-SHA256'));
        } catch (Throwable $e) {
            Log::error('Log upload ' . $server . ': ' . $e->getMessage());

            return $this->answer(500, 0, 'The ladder could not store this piece. Try again later.');
        }

        return $this->answer($r['status'], $r['size'], $r['message']);
    }

    private function answer(int $status, int $size, string $message)
    {
        return $this->response->withStatus($status)->withType('application/json')
            ->withHeader('Cache-Control', 'no-store')
            ->withStringBody((string)json_encode(['ok' => $status < 300, 'size' => $size, 'message' => $message]));
    }
}
