<?php

namespace App\Modules\Archives\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Archives\Models\Box;
use App\Modules\Archives\Services\LabelPrinter;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Identity\Models\User;
use App\Support\Http\Problem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** QR code et étiquettes imprimables des boîtes ; chaque impression est journalisée. */
class LabelController extends Controller
{
    private const MAX_BATCH = 100;

    public function __construct(private readonly LabelPrinter $printer, private readonly AuditLogger $audit) {}

    public function qr(Box $box): Response
    {
        $this->authorize('view', $box);

        return response($this->printer->qrSvg($box->reference), 200, [
            'Content-Type' => 'image/svg+xml',
            'Cache-Control' => 'private, max-age=86400',
        ]);
    }

    public function single(Request $request, Box $box): Response
    {
        $this->authorize('view', $box);
        abort_unless((bool) $request->user()?->can('label.print'), 403);

        $pdf = $this->printer->pdf(collect([$box->load('service')]), sheet: false);
        $this->audit->record('label.print', $box);

        return $this->pdfResponse($pdf, "{$box->reference}.pdf");
    }

    public function batch(Request $request): Response|JsonResponse
    {
        abort_unless((bool) $request->user()?->can('label.print'), 403);
        $request->validate([
            'box_ids' => ['required', 'array', 'max:'.self::MAX_BATCH],
            'box_ids.*' => ['uuid'],
        ], ['box_ids.required' => 'Sélectionnez au moins une boîte.']);

        /** @var User $user */
        $user = $request->user();
        $boxes = Box::query()->visibleTo($user)->with('service')
            ->whereIn('id', (array) $request->input('box_ids'))->orderBy('reference')->get();
        if ($boxes->isEmpty()) {
            return Problem::invalid(['box_ids' => ['Sélectionnez au moins une boîte.']]);
        }

        $pdf = $this->printer->pdf($boxes, sheet: true);
        foreach ($boxes as $box) {
            $this->audit->record('label.print', $box, context: ['planche' => $boxes->count()]);
        }

        return $this->pdfResponse($pdf, 'etiquettes.pdf');
    }

    private function pdfResponse(string $pdf, string $filename): Response
    {
        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$filename.'"',
        ]);
    }
}
