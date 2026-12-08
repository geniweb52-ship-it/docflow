<?php

namespace App\Modules\Documents\Services;

use Illuminate\Support\Facades\Process;
use RuntimeException;

/**
 * Extraction du texte d'un fichier sain (DIG-007, §4.4). Le texte reste indicatif : l'original n'est jamais modifié,
 * et le PDF/A produit pour un scan est un dérivé séparé (DIG-005).
 *
 * - PDF : le texte natif (pdftotext) suffit s'il est assez dense ; sinon ocrmypdf reconnaît les pages
 *   et produit un PDF/A cherchable.
 * - Image (JPEG, PNG, TIFF) : tesseract.
 * - Formats bureautiques : déjà du texte, pas d'OCR (« non applicable »).
 */
class Ocr
{
    public const STATUS_PENDING = 'en_attente';

    public const STATUS_RUNNING = 'en_cours';

    public const STATUS_DONE = 'termine';

    public const STATUS_FAILED = 'echec';

    public const STATUS_NOT_APPLICABLE = 'non_applicable';

    private const IMAGES = ['image/jpeg', 'image/png', 'image/tiff'];

    public function enabled(): bool
    {
        return config('docflow.ocr.driver') === 'ocrmypdf';
    }

    public function applies(string $mime): bool
    {
        return $mime === 'application/pdf' || in_array($mime, self::IMAGES, true);
    }

    /**
     * @param  string  $derivativePath  chemin absolu où écrire le PDF/A dérivé, si un OCR de PDF a lieu
     * @return array{text: string, language: string, engine: string, derivative: bool}
     *
     * @throws RuntimeException si un outil échoue ou manque
     */
    public function extract(string $absolutePath, string $mime, string $derivativePath): array
    {
        $languages = (string) config('docflow.ocr.languages');

        if ($mime === 'application/pdf') {
            $native = $this->nativePdfText($absolutePath);
            if ($native !== null) {
                return ['text' => $native, 'language' => $languages, 'engine' => 'Texte natif du PDF (pdftotext)', 'derivative' => false];
            }

            $sidecar = $derivativePath.'.txt';
            if (! is_dir(dirname($derivativePath))) {
                mkdir(dirname($derivativePath), 0750, true);
            }
            $this->run([
                $this->bin('ocrmypdf'), '--force-ocr', '--output-type', 'pdfa', '--language', $languages,
                '--sidecar', $sidecar, '--quiet', $absolutePath, $derivativePath,
            ]);
            $text = is_file($sidecar) ? (string) file_get_contents($sidecar) : '';
            @unlink($sidecar);

            return ['text' => $this->clean($text), 'language' => $languages, 'engine' => 'ocrmypdf / Tesseract', 'derivative' => true];
        }

        if (in_array($mime, self::IMAGES, true)) {
            $text = $this->run([$this->bin('tesseract'), $absolutePath, 'stdout', '-l', $languages]);

            return ['text' => $this->clean($text), 'language' => $languages, 'engine' => 'Tesseract', 'derivative' => false];
        }

        throw new RuntimeException("Format sans OCR : {$mime}");
    }

    /** Texte natif d'un PDF, ou null s'il est absent ou trop maigre (PDF scanné). */
    private function nativePdfText(string $path): ?string
    {
        $text = $this->clean($this->run([$this->bin('pdftotext'), '-layout', '-enc', 'UTF-8', $path, '-']));
        $info = $this->run([$this->bin('pdfinfo'), $path]);
        $pages = preg_match('/^Pages:\s+(\d+)/m', $info, $m) === 1 ? max(1, (int) $m[1]) : 1;

        return mb_strlen(preg_replace('/\s+/u', '', $text) ?? '') >= $pages * (int) config('docflow.ocr.native_text_min_chars_per_page') ? $text : null;
    }

    /** @param  list<string>  $command */
    private function run(array $command): string
    {
        $result = Process::timeout((int) config('docflow.ocr.timeout'))->run($command);
        if (! $result->successful()) {
            $error = trim($result->errorOutput()) ?: "code {$result->exitCode()}";
            throw new RuntimeException(basename($command[0]).' : '.mb_substr($error, 0, 200));
        }

        return $result->output();
    }

    private function bin(string $tool): string
    {
        return (string) config("docflow.ocr.binaries.{$tool}");
    }

    /** Espaces normalisés, caractères de contrôle retirés, longueur bornée. */
    private function clean(string $text): string
    {
        $text = preg_replace('/[^\P{C}\n\t]/u', '', $text) ?? '';
        $text = preg_replace("/[ \t]+/u", ' ', $text) ?? '';
        $text = trim(preg_replace("/\n{3,}/u", "\n\n", $text) ?? '');

        return mb_substr($text, 0, (int) config('docflow.ocr.max_chars'));
    }
}
