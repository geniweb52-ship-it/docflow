<?php

namespace App\Modules\Reporting\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Models\AuditEvent;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Documents\Models\Document;
use App\Modules\Identity\Models\User;
use App\Support\Http\TabularExport;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\Response;

/**
 * Rapport des consultations de documents (CDC §4.13), tiré du journal d'audit : ouvertures journalisées
 * (documents confidentiels ou secrets, et tout accès par partage) et téléchargements (toujours journalisés).
 * Limité aux documents du périmètre de la personne, sur une période d'un an au plus (30 derniers jours par défaut).
 * Le rapport dit qui a consulté quoi : il est réservé aux personnes qui lisent le journal d'audit.
 */
class ConsultationReportController extends Controller
{
    public const ACTIONS = ['document.view' => 'Consultation', 'document.download' => 'Téléchargement'];

    public function export(Request $request, AuditLogger $audit): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->can('audit.view') && $user->can('document.view') && $user->can('export.run'), 403);
        $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);
        $tz = (string) config('app.timezone');
        $to = $request->filled('to') ? Carbon::parse((string) $request->query('to'), $tz)->endOfDay() : Carbon::now($tz)->endOfDay();
        $from = $request->filled('from') ? Carbon::parse((string) $request->query('from'), $tz)->startOfDay() : $to->copy()->subDays(29)->startOfDay();
        if ($from->lt($to->copy()->subYear())) {
            $from = $to->copy()->subYear()->addDay()->startOfDay();
        }

        $events = AuditEvent::query()
            ->whereIn('action', array_keys(self::ACTIONS))
            ->where('object_type', 'document')
            ->whereIn('object_id', Document::query()->visibleTo($user)->select('id'))
            ->whereBetween('occurred_at', [$from, $to])
            ->orderBy('occurred_at')->get();
        $documents = Document::query()->with(['service', 'level'])->whereIn('id', $events->pluck('object_id')->unique())->get()->keyBy('id');
        $names = User::withTrashed()->whereIn('id', $events->pluck('actor_id')->filter()->unique())->pluck('name', 'id');

        $audit->record('export.run', 'report', context: [
            'export' => 'consultations', 'lignes' => $events->count(), 'du' => $from->toDateString(), 'au' => $to->toDateString(),
            'format' => $request->query('format') === 'xlsx' ? 'xlsx' : 'csv',
        ], objectReference: 'consultations');

        return TabularExport::download($request, 'consultations', ['Date', 'Action', 'Document', 'Intitulé', 'Service', 'Confidentialité', 'Par', 'Accès', 'Version'],
            $events->map(function (AuditEvent $e) use ($documents, $names) {
                /** @var Document|null $document */
                $document = $documents->get($e->object_id);

                return [
                    TabularExport::dateTime($e->occurred_at), self::ACTIONS[$e->action], $e->object_reference ?? $document?->reference,
                    $document?->title, $document?->service->name, $document?->level->label, $names[$e->actor_id] ?? $e->actor_label,
                    ($e->context['acces'] ?? null) === 'partage' ? 'Partage' : 'Périmètre', $e->context['version'] ?? null,
                ];
            }), 'Consultations');
    }
}
