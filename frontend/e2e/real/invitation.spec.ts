import { existsSync, readFileSync, statSync } from 'node:fs'
import { fileURLToPath } from 'node:url'
import { expect, test } from '@playwright/test'
import { login, logout, PASSWORD, watchServerErrors } from './helpers'

/**
 * Invitation contre l'API réelle : l'administrateur crée le compte, le courriel part (en test, il est écrit
 * dans le journal Laravel : MAIL_MAILER=log), le nouvel utilisateur suit le lien, choisit son mot de passe
 * et se connecte. Un lien déjà utilisé est refusé.
 */
const LOG = fileURLToPath(new URL('../../../backend/storage/logs/laravel.log', import.meta.url))

/** Taille actuelle du journal : seuls les courriels écrits après ce repère seront lus. */
const logMark = () => (existsSync(LOG) ? statSync(LOG).size : 0)

/** Lien d'invitation envoyé à cette adresse depuis le repère (corps du courriel en quoted-printable), attendu jusqu'à 10 s. */
async function invitationLink(email: string, since: number): Promise<string> {
  let link: string | undefined
  await expect
    .poll(
      () => {
        const raw = readFileSync(LOG)
          .subarray(since)
          .toString('utf8')
          .replace(/=\r?\n/g, '')
        // Partie texte en clair (« token=40… ») ou quoted-printable (« token=3D40… ») : on ne décode rien d'autre,
        // un jeton qui commence par deux chiffres serait sinon pris pour un octet encodé
        const found = [...raw.matchAll(/https?:\/\/[^\s"<>)\]]+?\/invitation\?email=(?:3D)?([^&\s"]+)&(?:amp;)?token=(?:3D)?([a-f0-9]{64})/g)]
          .filter((m) => decodeURIComponent(m[1]!) === email)
          .at(-1)
        link = found && `/invitation?email=${found[1]}&token=${found[2]}`
        return link
      },
      { message: `courriel d’invitation pour ${email} dans ${LOG}`, timeout: 10_000 },
    )
    .toBeTruthy()
  return link!
}

test('invitation par courriel : création, renvoi, choix du mot de passe et connexion', async ({ page }) => {
  const errors = watchServerErrors(page)
  const email = 'n.diouf@dcs.example'

  await login(page, 'admin', { mfa: true })
  await page.goto('/admin/utilisateurs')
  await page.getByRole('button', { name: /Nouvel utilisateur/ }).click()
  const dialog = page.getByRole('dialog')
  const beforeCreate = logMark()
  await dialog.getByLabel('Nom complet').fill('Ndèye Diouf')
  await dialog.getByLabel('Identifiant').fill('n.diouf')
  await dialog.getByLabel('Courriel').fill(email)
  await dialog.getByLabel('Service').selectOption({ label: 'Achats' })
  await dialog.getByRole('checkbox', { name: /^Agent/ }).check()
  await dialog.getByRole('button', { name: 'Créer et inviter' }).click()
  await expect(page.getByText(`Invitation envoyée à ${email}.`)).toBeVisible()
  const first = await invitationLink(email, beforeCreate)

  // Renvoi : un nouveau lien remplace le premier
  const beforeResend = logMark()
  await page.getByRole('button', { name: 'Renvoyer l’invitation à Ndèye Diouf' }).click()
  await expect(page.getByText(/Invitation renvoyée à n\.diouf@dcs\.example/)).toBeVisible()
  const link = await invitationLink(email, beforeResend)
  expect(link).not.toBe(first)
  await logout(page)

  await page.goto(first)
  await expect(page.getByRole('heading', { name: 'Lien d’invitation invalide' })).toBeVisible()

  await page.goto(link)
  await expect(page.getByRole('heading', { name: 'Bienvenue, Ndèye Diouf' })).toBeVisible()
  await page.getByLabel('Nouveau mot de passe').fill(PASSWORD)
  await page.getByLabel('Confirmer le mot de passe').fill('autre-chose-2026')
  await page.getByRole('button', { name: 'Activer mon compte' }).click()
  await expect(page.getByText('Les deux mots de passe ne correspondent pas.')).toBeVisible()
  await page.getByLabel('Confirmer le mot de passe').fill(PASSWORD)
  await page.getByRole('button', { name: 'Activer mon compte' }).click()
  await expect(page.getByRole('heading', { name: 'Votre compte est activé' })).toBeVisible()

  await page.getByRole('link', { name: 'Aller à la connexion' }).click()
  await login(page, 'n.diouf')
  await expect(page).toHaveURL(/\/$/)

  // Le lien ne sert qu'une fois
  await logout(page)
  await page.goto(link)
  await expect(page.getByRole('heading', { name: 'Lien d’invitation invalide' })).toBeVisible()
  expect(errors).toEqual([])
})
