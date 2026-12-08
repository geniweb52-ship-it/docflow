<?php

namespace App\Modules\Documents\Services;

use RuntimeException;

/**
 * Analyse antivirus d'un fichier déposé (CDC §6.4).
 * - « clamav » : démon clamd joint en TCP, commande INSTREAM (le fichier est envoyé par blocs).
 * - « none » : aucune analyse (développement uniquement) ; le résultat le signale.
 */
class Antivirus
{
    /** Taille des blocs envoyés à clamd. */
    private const BLOCK = 64 * 1024;

    /**
     * @return array{clean: bool, engine: string, signature: string|null}
     *
     * @throws RuntimeException si clamd est injoignable ou répond de façon inattendue
     */
    public function scan(string $absolutePath): array
    {
        $driver = (string) config('docflow.antivirus.driver');
        if ($driver === 'none') {
            return ['clean' => true, 'engine' => 'aucun (analyse désactivée)', 'signature' => null];
        }
        if ($driver !== 'clamav') {
            throw new RuntimeException("Antivirus inconnu : {$driver}");
        }

        return $this->clamav($absolutePath);
    }

    /** @return array{clean: bool, engine: string, signature: string|null} */
    private function clamav(string $path): array
    {
        $host = (string) config('docflow.antivirus.host');
        $port = (int) config('docflow.antivirus.port');
        $timeout = (int) config('docflow.antivirus.timeout');

        $socket = @stream_socket_client("tcp://{$host}:{$port}", $errno, $error, $timeout);
        if ($socket === false) {
            throw new RuntimeException("ClamAV injoignable ({$host}:{$port}) : {$error}");
        }
        stream_set_timeout($socket, $timeout);

        $file = fopen($path, 'rb');
        if ($file === false) {
            fclose($socket);
            throw new RuntimeException('Fichier illisible pour l’analyse antivirus.');
        }

        try {
            fwrite($socket, "zINSTREAM\0");
            while (! feof($file)) {
                $block = (string) fread($file, self::BLOCK);
                if ($block === '') {
                    break;
                }
                fwrite($socket, pack('N', strlen($block)).$block);
            }
            fwrite($socket, pack('N', 0));
            $reply = trim((string) stream_get_contents($socket), "\0\r\n ");
        } finally {
            fclose($file);
            fclose($socket);
        }

        // « stream: OK » ou « stream: Eicar-Signature FOUND »
        if (str_ends_with($reply, 'OK')) {
            return ['clean' => true, 'engine' => 'ClamAV', 'signature' => null];
        }
        if (str_ends_with($reply, 'FOUND')) {
            $signature = trim(substr($reply, (int) strpos($reply, ':') + 1, -strlen('FOUND')));

            return ['clean' => false, 'engine' => 'ClamAV', 'signature' => $signature];
        }

        throw new RuntimeException("Réponse ClamAV inattendue : {$reply}");
    }
}
