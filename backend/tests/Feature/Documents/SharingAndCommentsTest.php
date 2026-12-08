<?php

use App\Modules\Audit\Models\AuditEvent;
use App\Modules\Classification\Models\DocumentType;
use App\Modules\Documents\Models\Document;
use App\Modules\Documents\Models\DocumentShare;
use App\Modules\Documents\Notifications\DocumentCommented;
use App\Modules\Documents\Notifications\DocumentShared;
use App\Modules\Identity\Models\User;
use App\Modules\Organization\Models\Service;
use Database\Seeders\DemoDocumentSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    $this->seed(DemoDocumentSeeder::class);
});

function depositFor(User $user, string $level = 'interne'): string
{
    return signIn($user)->post('/api/v1/documents', [
        'title' => 'Contrat de fourniture de teck',
        'document_type_id' => DocumentType::query()->where('code', 'CTR')->value('id'),
        'service_id' => Service::query()->where('code', 'ACH')->value('id'),
        'confidentiality' => $level,
        'date' => '2026-03-02',
        'metadata' => ['cocontractant' => 'Bois du Sahel', 'date_signature' => '2026-03-01'],
        'file' => UploadedFile::fake()->createWithContent('c.pdf', "%PDF-1.4\n% test\n"),
    ], ['Accept' => 'application/json'])->assertCreated()->json('data.id');
}

it('partage un document hors périmètre en consultation seule, puis retire le partage', function () {
    Notification::fake();
    $owner = makeUser(['agent']);
    $id = depositFor($owner);
    $colleague = makeUser(['agent'], service: 'TEC', attributes: ['name' => 'Moussa Diallo']);

    signIn($colleague)->getJson("/api/v1/documents/{$id}")->assertForbidden();

    signIn($owner)->getJson("/api/v1/documents/{$id}/share-candidates?q=moussa")->assertOk()
        ->assertJsonPath('data.0.id', $colleague->id)
        ->assertJsonPath('data.0.in_scope', false);
    $share = signIn($owner)->postJson("/api/v1/documents/{$id}/shares", ['recipient_id' => $colleague->id, 'days' => 7, 'message' => 'Pour avis'])
        ->assertCreated()
        ->assertJsonPath('data.active', true)
        ->json('data');
    signIn($owner)->postJson("/api/v1/documents/{$id}/shares", ['recipient_id' => $colleague->id])->assertConflict();
    Notification::assertSentTo($colleague, DocumentShared::class);

    // Consultation, aperçu et texte OCR permis ; téléchargement, modification et nouvelle version refusés
    signIn($colleague)->getJson("/api/v1/documents/{$id}")->assertOk()->assertJsonPath('data.access', 'partage');
    $version = signIn($owner)->getJson("/api/v1/documents/{$id}")->json('data.current_file.id');
    signIn($colleague)->getJson("/api/v1/files/{$version}/preview")->assertOk();
    signIn($colleague)->getJson("/api/v1/files/{$version}/download")->assertForbidden();
    signIn($colleague)->patchJson("/api/v1/documents/{$id}", ['keywords' => ['x']])->assertForbidden();
    signIn($colleague)->getJson("/api/v1/documents/{$id}/shares")->assertForbidden();
    signIn($colleague)->getJson('/api/v1/documents/shared-with-me')->assertOk()
        ->assertJsonPath('data.0.document.id', $id)
        ->assertJsonPath('data.0.message', 'Pour avis');
    // Le document partagé ne rejoint pas les listes ni la recherche du périmètre
    signIn($colleague)->getJson('/api/v1/documents')->assertJsonPath('meta.total', 0);

    expect(AuditEvent::query()->where('object_id', $id)->where('action', 'document.view')->value('context'))->toEqual(['acces' => 'partage']);

    signIn($colleague)->deleteJson("/api/v1/shares/{$share['id']}")->assertForbidden();
    signIn($owner)->deleteJson("/api/v1/shares/{$share['id']}")->assertNoContent();
    signIn($colleague)->getJson("/api/v1/documents/{$id}")->assertForbidden();
    signIn($colleague)->getJson('/api/v1/documents/shared-with-me')->assertJsonCount(0, 'data');
    expect(AuditEvent::query()->where('object_id', $id)->whereIn('action', ['document.share', 'document.share_revoke'])->count())->toBe(2);
});

it('refuse un destinataire non habilité au niveau du document, et un partage expiré ne donne plus accès', function () {
    Notification::fake();
    $owner = makeUser(['agent'], level: 'confidentiel');
    $id = depositFor($owner, 'confidentiel');
    $internal = makeUser(['agent'], service: 'TEC', level: 'interne');
    $cleared = makeUser(['agent'], service: 'TEC', level: 'confidentiel');

    signIn($owner)->postJson("/api/v1/documents/{$id}/shares", ['recipient_id' => $internal->id])->assertUnprocessable()
        ->assertJsonPath('errors.recipient_id.0', "{$internal->name} n’est pas habilité(e) au niveau « Confidentiel ».");
    signIn($owner)->getJson("/api/v1/documents/{$id}/share-candidates")->assertOk()
        ->assertJsonMissing(['id' => $internal->id]);
    signIn($owner)->postJson("/api/v1/documents/{$id}/shares", ['recipient_id' => $cleared->id, 'days' => 120])->assertUnprocessable();
    // Seul quelqu'un qui voit le document dans son périmètre peut le partager
    signIn(makeUser(['agent'], service: 'TEC', level: 'confidentiel'))->postJson("/api/v1/documents/{$id}/shares", ['recipient_id' => $cleared->id])->assertForbidden();

    signIn($owner)->postJson("/api/v1/documents/{$id}/shares", ['recipient_id' => $cleared->id, 'days' => 1])->assertCreated();
    signIn($cleared)->getJson("/api/v1/documents/{$id}")->assertOk();

    Carbon::setTestNow(Carbon::now()->addDays(2));
    signIn($cleared)->getJson("/api/v1/documents/{$id}")->assertForbidden();
    Carbon::setTestNow();
    expect(DocumentShare::query()->count())->toBe(1);
});

it('ajoute et retire des commentaires, et prévient le propriétaire', function () {
    Notification::fake();
    $owner = makeUser(['agent']);
    $id = depositFor($owner);
    $reader = makeUser(['agent']);

    signIn($reader)->postJson("/api/v1/documents/{$id}/comments", ['body' => ''])->assertUnprocessable()
        ->assertJsonPath('errors.body.0', 'Écrivez un commentaire (2 à 2 000 caractères).');
    $comment = signIn($reader)->postJson("/api/v1/documents/{$id}/comments", ['body' => 'Montant à vérifier avec la DAF.'])->assertCreated()
        ->assertJsonPath('data.can_delete', true)
        ->json('data');
    Notification::assertSentTo($owner, DocumentCommented::class);

    signIn($owner)->getJson("/api/v1/documents/{$id}/comments")->assertOk()
        ->assertJsonPath('data.0.body', 'Montant à vérifier avec la DAF.')
        ->assertJsonPath('data.0.can_delete', false);
    signIn($owner)->deleteJson("/api/v1/comments/{$comment['id']}")->assertForbidden();
    signIn($reader)->deleteJson("/api/v1/comments/{$comment['id']}")->assertOk()->assertJsonPath('data.deleted', true)->assertJsonPath('data.body', null);

    // Hors périmètre et sans partage : ni lecture ni écriture
    signIn(makeUser(['agent'], service: 'TEC'))->getJson("/api/v1/documents/{$id}/comments")->assertForbidden();
    // Le texte du commentaire n'entre pas dans le journal
    expect(json_encode(AuditEvent::query()->where('action', 'document.comment')->value('context')))->not->toContain('DAF');
});

it('envoie aussi les notifications par courriel quand c’est activé et que la personne ne l’a pas coupé', function () {
    Notification::fake();
    $owner = makeUser(['agent']);
    $id = depositFor($owner);
    $document = Document::query()->findOrFail($id);
    $reader = makeUser(['agent']);

    config(['docflow.notifications.mail' => false]);
    $owner->notify(new DocumentCommented($document, $reader));
    Notification::assertSentTo($owner, DocumentCommented::class, fn ($n, array $channels) => $channels === ['database']);

    config(['docflow.notifications.mail' => true]);
    $owner->notify(new DocumentCommented($document, $reader));
    Notification::assertSentTo($owner, DocumentCommented::class, function (DocumentCommented $n, array $channels) use ($owner, $document, $id) {
        if ($channels !== ['database', 'mail']) {
            return false;
        }
        $mail = $n->toMail($owner);

        return $mail instanceof MailMessage
            && $mail->subject === "DocFlow — Nouveau commentaire — {$document->reference}"
            && str_ends_with((string) $mail->actionUrl, "/documents/{$id}?onglet=commentaires")
            && ! str_contains(implode(' ', $mail->introLines), $document->title);
    });

    signIn($owner)->patchJson('/api/v1/me/preferences', ['email_notifications' => false])->assertOk()->assertJsonPath('email_notifications', false);
    Notification::fake();
    $owner->refresh()->notify(new DocumentCommented($document, $reader));
    Notification::assertSentTo($owner, DocumentCommented::class, fn ($n, array $channels) => $channels === ['database']);
});
