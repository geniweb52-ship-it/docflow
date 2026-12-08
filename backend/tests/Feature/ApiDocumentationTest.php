<?php

it('réserve la documentation de l’API à l’administration et la décrit en OpenAPI', function () {
    // L'analyse complète du code dépasse les 128 Mo par défaut de PHP en ligne de commande (512 Mo dans Docker)
    ini_set('memory_limit', '1G');
    $this->get('/docs/api.json')->assertForbidden();
    signIn(makeUser(['agent']))->get('/docs/api.json')->assertForbidden();

    $spec = signIn(makeUser(['admin_fonctionnel'], mfa: true))->get('/docs/api.json')->assertOk()->json();
    expect($spec['openapi'])->toStartWith('3.1')
        ->and($spec['info']['title'])->toBe('DocFlow — documentation de l’API')
        ->and($spec['paths'])->toHaveKeys(['/documents', '/boxes/{box}', '/documents/{document}/shares', '/search'])
        ->and($spec['components']['securitySchemes']['apiKey']['in'])->toBe('cookie');
});
