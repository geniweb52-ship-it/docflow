<?php

namespace App\Modules\Workflow\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Archives\Models\Inventory;
use App\Modules\Archives\Models\Loan;
use App\Modules\Documents\Models\Document;
use App\Modules\Documents\Models\DocumentVersion;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Support\InactiveAccounts;
use App\Modules\Reporting\Services\DashboardMetrics;
use App\Modules\Retention\Models\Disposal;
use App\Modules\Retention\Services\RetentionSchedule;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Tâches de l'utilisateur (GET /tasks), selon ses droits et son périmètre : demandes de prêt à valider, prêts à remettre,
 * prêts en retard à relancer, ses propres emprunts à rendre, échéances de conservation atteintes, propositions
 * d'élimination qui attendent son avis, écarts d'inventaire, alertes d'intégrité, comptes inactifs.
 */
class TaskController extends Controller
{
    /** Un prêt en retard devient urgent au-delà de ce nombre de jours. */
    private const URGENT_LATE_DAYS = 7;

    /** Mes emprunts apparaissent dans mes tâches ce nombre de jours avant l'échéance. */
    private const RETURN_SOON_DAYS = 3;

    public function __construct(private readonly RetentionSchedule $schedule) {}

    public function index(Request $request, DashboardMetrics $metrics): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $tasks = [];

        if ($user->can('loan.approve')) {
            $loans = $metrics->loans($user)->where('status', Loan::REQUESTED)
                ->with(['box', 'folder', 'requester.service'])->orderBy('requested_at')->get();
            foreach ($loans as $loan) {
                $tasks[] = $this->task("l-{$loan->id}", 'pret', 'Demande de prêt — '.($loan->folder->title ?? $loan->box->title), $loan->reference,
                    'Service '.($loan->requester?->service->name ?? '—'), $this->dueLabel($loan->requested_at), false, 'Examiner', '/archives/prets?tab=demandes');
            }
        }

        if ($user->can('loan.approve')) {
            // Prêts approuvés : l'objet attend d'être remis à l'emprunteur
            $approved = $metrics->loans($user)->where('status', Loan::APPROVED)
                ->with(['box', 'folder', 'requester'])->orderBy('updated_at')->get();
            foreach ($approved as $loan) {
                $tasks[] = $this->task("r-{$loan->id}", 'remise', 'À remettre — '.($loan->folder->title ?? $loan->box->title), $loan->reference,
                    'Pour '.($loan->requester->name ?? '—'), $this->dueLabel($loan->updated_at), false, 'Remettre', '/archives/prets?tab=demandes');
            }

            // Prêts sortis dont l'échéance est passée : relancer l'emprunteur (urgent au-delà d'une semaine)
            $overdue = $metrics->loans($user)->overdue()->with(['box', 'folder', 'requester'])->orderBy('due_at')->get();
            foreach ($overdue as $loan) {
                $late = $loan->daysLate();
                $tasks[] = $this->task("o-{$loan->id}", 'retard', 'Prêt en retard — '.($loan->folder->title ?? $loan->box->title), $loan->reference,
                    'Emprunté par '.($loan->requester->name ?? '—'), "{$late} j de retard", $late >= self::URGENT_LATE_DAYS, 'Relancer', '/archives/prets?tab=retard');
            }
        }

        if ($user->can('loan.request')) {
            // Mes propres emprunts à rendre : en retard ou échéance dans les prochains jours
            $mine = Loan::query()->where('requester_id', $user->id)->where('status', Loan::OUT)
                ->where('due_at', '<=', Carbon::now()->addDays(self::RETURN_SOON_DAYS))
                ->with(['box', 'folder'])->orderBy('due_at')->get();
            foreach ($mine as $loan) {
                $late = $loan->daysLate();
                $tasks[] = $this->task("m-{$loan->id}", 'retour', 'À rendre — '.($loan->folder->title ?? $loan->box->title), $loan->reference,
                    'Échéance le '.$loan->due_at->timezone((string) config('app.timezone'))->format('d/m/Y'),
                    $late > 0 ? "{$late} j de retard" : 'Bientôt', $late > 0, 'Voir', '/archives/prets?tab=miennes');
            }
        }

        if ($user->can('retention.view')) {
            // Échéances atteintes, hors propositions en cours et gels juridiques : une seule tâche récapitulative
            $now = Carbon::now();
            $due = collect($this->schedule->itemsFor($user))
                ->reject(fn (array $i) => $i['in_proposal'] || $i['legal_hold'])
                ->filter(fn (array $i) => $i['due_at']->lte($now));
            if ($due->isNotEmpty()) {
                $count = $due->count();
                $tasks[] = $this->task('c-echues', 'conservation', 'Échéances de conservation atteintes', $count.' élément'.($count > 1 ? 's' : ''),
                    'Sort final à décider (élimination, tri ou versement)', $this->dueLabel(Carbon::parse($due->min('due_at'))), false, 'Traiter', '/conservation');
            }
        }

        if ($user->can('disposal.approve')) {
            $disposals = Disposal::query()->where('status', Disposal::PENDING)
                ->where(fn (Builder $q) => $q->whereNull('created_by')->orWhere('created_by', '!=', $user->id))
                ->whereDoesntHave('approvals', fn (Builder $q) => $q->where('approver_id', $user->id))
                ->withCount('approvals')->orderBy('created_at')->get();
            foreach ($disposals as $disposal) {
                $rank = (int) $disposal->getAttribute('approvals_count') + 1;
                $tasks[] = $this->task("p-{$disposal->id}", 'elimination', 'Proposition d’élimination — '.preg_replace('/^Élimination — /u', '', $disposal->title), $disposal->reference,
                    ($rank === 1 ? '1re' : "{$rank}e").' validation requise', $this->dueLabel($disposal->created_at), false, 'Valider', '/conservation?tab=propositions');
            }
        }

        if ($user->can('inventory.view')) {
            $inventories = Inventory::query()->where('status', Inventory::OPEN)->withTotals()->orderBy('started_at')->get()
                ->filter(fn (Inventory $i) => (int) $i->discrepancies_count > 0);
            foreach ($inventories as $inventory) {
                $tasks[] = $this->task("i-{$inventory->id}", 'inventaire', 'Écarts à traiter — '.$inventory->zone_label, $inventory->reference,
                    $inventory->discrepancies_count.' écart'.($inventory->discrepancies_count > 1 ? 's' : '').' constaté'.($inventory->discrepancies_count > 1 ? 's' : ''),
                    $this->dueLabel($inventory->started_at), false, 'Ouvrir', "/archives/inventaires/{$inventory->id}");
            }
        }

        if ($user->can('document.view')) {
            $versions = DocumentVersion::query()->where('is_current', true)->where('integrity_ok', false)
                ->whereHas('document', fn (Builder $q) => $q->visibleTo($user))->with('document')->get();
            foreach ($versions as $version) {
                /** @var Document $document */
                $document = $version->document;
                $tasks[] = $this->task("d-{$version->id}", 'integrite', 'Empreinte SHA-256 divergente', $document->reference,
                    "{$document->title} · version {$version->version_no}", 'Urgent', true, 'Analyser', "/documents/{$document->id}");
            }
        }

        if ($user->can('admin.access')) {
            $inactive = InactiveAccounts::count();
            if ($inactive > 0) {
                $days = InactiveAccounts::days();
                $tasks[] = $this->task('u-inactifs', 'comptes', 'Comptes inactifs à examiner', "{$inactive} compte".($inactive > 1 ? 's' : ''),
                    "Aucune connexion depuis {$days} jours", 'Revue périodique', false, 'Examiner', '/admin/utilisateurs?inactive=1');
            }
        }

        // Les alertes urgentes d'abord, puis l'ordre des modules
        usort($tasks, fn (array $a, array $b) => $b['urgent'] <=> $a['urgent']);

        return response()->json(['data' => $tasks]);
    }

    private function dueLabel(?Carbon $date): string
    {
        return $date === null || $date->isToday() ? 'Aujourd’hui' : $date->format('d/m');
    }

    /** @return array{id: string, kind: string, title: string, reference: string, context: string, due_label: string, urgent: bool, action: string, href: string} */
    private function task(string $id, string $kind, string $title, string $reference, string $context, string $dueLabel, bool $urgent, string $action, string $href): array
    {
        return ['id' => "t-{$id}", 'kind' => $kind, 'title' => $title, 'reference' => $reference, 'context' => $context, 'due_label' => $dueLabel, 'urgent' => $urgent, 'action' => $action, 'href' => $href];
    }
}
