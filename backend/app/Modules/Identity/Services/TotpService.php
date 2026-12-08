<?php

namespace App\Modules\Identity\Services;

use App\Modules\Identity\Models\User;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use PragmaRX\Google2FA\Google2FA;

/**
 * Codes TOTP à 6 chiffres (RFC 6238), compatibles avec les applications d'authentification.
 * Un code déjà utilisé est refusé (protection contre le rejeu).
 */
class TotpService
{
    /** Tolérance d'une période de 30 s avant et après, pour les horloges légèrement décalées. */
    private const WINDOW = 1;

    public function __construct(private readonly Google2FA $google2fa) {}

    public function generateSecret(): string
    {
        return $this->google2fa->generateSecretKey(32);
    }

    public function otpauthUrl(User $user, string $secret): string
    {
        return $this->google2fa->getQRCodeUrl((string) config('app.name', 'DocFlow'), $user->username, $secret);
    }

    /** QR code (SVG) du lien otpauth, à scanner avec l'application d'authentification. */
    public function qrSvg(string $otpauthUrl): string
    {
        return (new Writer(new ImageRenderer(new RendererStyle(200, 2), new SvgImageBackEnd)))->writeString($otpauthUrl);
    }

    /** Vérifie un code pour un secret encore non confirmé (activation de la MFA). */
    public function verifySecret(string $secret, string $code): bool
    {
        return $this->google2fa->verifyKey($secret, $this->normalize($code), self::WINDOW) !== false;
    }

    /**
     * Vérifie le code de l'utilisateur et mémorise la période utilisée pour refuser le rejeu.
     */
    public function verifyUser(User $user, string $code): bool
    {
        if ($user->mfa_secret === null) {
            return false;
        }
        $timestep = $this->google2fa->verifyKeyNewer($user->mfa_secret, $this->normalize($code), $user->mfa_last_timestep, self::WINDOW);
        if ($timestep === false) {
            return false;
        }
        $user->forceFill(['mfa_last_timestep' => $timestep === true ? $this->google2fa->getTimestamp() : $timestep])->save();

        return true;
    }

    /** Code courant (outil de démonstration en local uniquement). */
    public function currentCode(string $secret): string
    {
        return $this->google2fa->getCurrentOtp($secret);
    }

    private function normalize(string $code): string
    {
        return (string) preg_replace('/\s+/', '', $code);
    }
}
