import { createHmac } from 'node:crypto'
import { expect, type Page } from '@playwright/test'

/** Comptes créés par DemoUserSeeder (backend/README.md). */
export const PASSWORD = 'DocFlow-2026!'
export const DEMO_MFA_SECRET = 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP'

function base32(secret: string): Buffer {
  const alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'
  let bits = ''
  for (const c of secret.replace(/[\s=]/g, '').toUpperCase()) bits += alphabet.indexOf(c).toString(2).padStart(5, '0')
  return Buffer.from(bits.match(/.{8}/g)!.map((b) => parseInt(b, 2)))
}

function code(secret: string, step: number): string {
  const counter = Buffer.alloc(8)
  counter.writeBigUInt64BE(BigInt(step))
  const h = createHmac('sha1', base32(secret)).update(counter).digest()
  const o = h[h.length - 1]! & 0xf
  return String((h.readUInt32BE(o) & 0x7fffffff) % 1_000_000).padStart(6, '0')
}

/**
 * Code TOTP (RFC 6238). Le backend refuse un code déjà utilisé : on attend le pas suivant si ce compte
 * a déjà servi un code dans la fenêtre courante.
 */
const lastStep = new Map<string, number>()
export async function totp(account: string, secret = DEMO_MFA_SECRET): Promise<string> {
  let step = Math.floor(Date.now() / 30_000)
  if ((lastStep.get(account) ?? -1) >= step) {
    await new Promise((r) => setTimeout(r, (step + 1) * 30_000 - Date.now() + 500))
    step = Math.floor(Date.now() / 30_000)
  }
  lastStep.set(account, step)
  return code(secret, step)
}

export async function fillCredentials(page: Page, username: string, password = PASSWORD) {
  if (!new URL(page.url(), 'http://x').pathname.startsWith('/login')) await page.goto('/login')
  await page.getByLabel('Identifiant').fill(username)
  await page.getByLabel('Mot de passe').fill(password)
  await page.getByRole('button', { name: 'Se connecter' }).click()
}

/** Connexion complète ; `mfa` indique si le compte a la double authentification activée. */
export async function login(page: Page, username: string, { mfa = false, password = PASSWORD }: { mfa?: boolean; password?: string } = {}) {
  await fillCredentials(page, username, password)
  if (mfa) {
    await page.getByLabel('Code de vérification').fill(await totp(username))
    await page.getByRole('button', { name: 'Vérifier' }).click()
    // Code refusé (déjà servi dans cette fenêtre de 30 s, ou fenêtre qui bascule) : comme un humain, on saisit le suivant
    const refused = page.getByRole('alert').filter({ hasText: 'Code invalide ou expiré.' })
    const outcome = await Promise.race([
      page.waitForURL((url) => !url.pathname.startsWith('/login')).then(() => 'ok' as const),
      refused.waitFor().then(() => 'refused' as const),
    ])
    if (outcome === 'refused') {
      lastStep.set(username, Math.floor(Date.now() / 30_000))
      await page.getByLabel('Code de vérification').fill(await totp(username))
      await page.getByRole('button', { name: 'Vérifier' }).click()
    }
  }
  await page.waitForURL((url) => !url.pathname.startsWith('/login'))
  await expect(page.locator('#contenu')).toBeVisible()
}

export async function logout(page: Page) {
  await page.getByRole('button', { name: 'Se déconnecter' }).click()
  await page.waitForURL(/\/login/)
}

/** Relève les réponses de l'API en erreur serveur (5xx) : un parcours réel ne doit jamais en produire. */
export function watchServerErrors(page: Page): string[] {
  const errors: string[] = []
  page.on('response', (r) => {
    if (r.url().includes('/api/') && r.status() >= 500) errors.push(`${r.status()} ${r.request().method()} ${new URL(r.url()).pathname}`)
  })
  return errors
}
