<?php

namespace App\Modules\Archives\Services;

use App\Modules\Archives\Models\Box;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Collection;

/**
 * QR codes et étiquettes de boîtes (PHY-002). Le QR code contient la référence de la boîte :
 * le scan la résout via GET /scan/{code}.
 */
class LabelPrinter
{
    public function __construct(private readonly LocationTree $tree) {}

    public function qrSvg(string $content, int $size = 240): string
    {
        $writer = new Writer(new ImageRenderer(new RendererStyle($size, 1), new SvgImageBackEnd));

        return $writer->writeString($content);
    }

    /**
     * Une étiquette (format 12 × 6 cm) ou une planche A4 de 2 × 6 étiquettes.
     *
     * @param  Collection<int, Box>  $boxes  service chargé
     */
    public function pdf(Collection $boxes, bool $sheet): string
    {
        $labels = $boxes->map(fn (Box $box) => [
            'reference' => $box->reference,
            'title' => $box->title,
            'service' => $box->service->name,
            'location' => $this->tree->pathLabel($box->location_id),
            'qr' => 'data:image/svg+xml;base64,'.base64_encode($this->qrSvg($box->reference)),
        ]);

        $options = new Options;
        // Aucune ressource distante : tout est embarqué dans le HTML
        $options->setIsRemoteEnabled(false);
        $options->setDefaultFont('DejaVu Sans');
        $dompdf = new Dompdf($options);
        $dompdf->loadHtml(view('labels.boxes', ['labels' => $labels, 'sheet' => $sheet])->render());
        $dompdf->setPaper($sheet ? 'A4' : [0, 0, 340.16, 170.08], 'portrait');
        $dompdf->render();

        return (string) $dompdf->output();
    }
}
