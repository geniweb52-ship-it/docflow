import { expect, test } from '@playwright/test'
import { login, logout, totp, watchServerErrors } from './helpers'

test.describe('Profil (API réelle)', () => {
  test('changement de mot de passe : refus des erreurs, puis connexion avec le nouveau', async ({ page }) => {
    const errors = watchServerErrors(page)
    await login(page, 'k.ba')
    await page.goto('/profil')

    // Mot de passe actuel erroné : erreur sur le champ renvoyée par l'API
    await page.getByLabel('Mot de passe actuel').fill('pas-le-bon-mot-de-passe')
    await page.getByLabel('Nouveau mot de passe').fill('Archives-Dakar-2027!')
    await page.getByLabel('Confirmation').fill('Archives-Dakar-2027!')
    await page.getByRole('button', { name: 'Modifier le mot de passe' }).click()
    await expect(page.locator('#pw-current-err')).not.toBeEmpty()

    await page.getByLabel('Mot de passe actuel').fill('DocFlow-2026!')
    await page.getByRole('button', { name: 'Modifier le mot de passe' }).click()
    await expect(page.getByText('Mot de passe modifié.')).toBeVisible()

    await logout(page)
    await login(page, 'k.ba', { password: 'Archives-Dakar-2027!' })
    expect(errors).toEqual([])
  })

  test('sessions : fermer une autre session déconnecte l’autre navigateur', async ({ browser }) => {
    const a = await browser.newContext()
    const b = await browser.newContext({ userAgent: 'Mozilla/5.0 (X11; Linux x86_64) Firefox/140.0' })
    const pageA = await a.newPage()
    const pageB = await b.newPage()

    await login(pageA, 'f.sarr')
    await login(pageB, 'f.sarr')

    await pageA.goto('/profil')
    const sessions = pageA.getByRole('region', { name: 'Sessions actives' }).or(pageA.locator('[aria-labelledby="sess-title"]'))
    await expect(sessions.getByText('Session actuelle')).toBeVisible()
    // D'autres specs ont pu laisser des sessions de ce compte : on cible celle du navigateur B (Firefox)
    const other = sessions.getByRole('listitem').filter({ hasText: 'Firefox' })
    await expect(other).toHaveCount(1)
    await other.getByRole('button', { name: 'Fermer' }).click()
    await expect(pageA.getByText('Session fermée.')).toBeVisible()
    await expect(other).toHaveCount(0)

    // L'autre navigateur perd sa session à la requête suivante
    await pageB.goto('/profil')
    await expect(pageB).toHaveURL(/\/login/)
    await a.close()
    await b.close()
  })

  test('MFA obligatoire non activée : accès limité au profil jusqu’à l’enrôlement', async ({ browser }) => {
    // L'administration réinitialise le MFA de la direction
    const admin = await (await browser.newContext()).newPage()
    await login(admin, 'a.ndour', { mfa: true })
    await admin.goto('/admin/utilisateurs')
    await admin.getByRole('button', { name: 'Réinitialiser le MFA de Moussa Diallo' }).click()
    await admin.getByRole('dialog').getByLabel(/Motif/).fill('Téléphone perdu')
    await admin.getByRole('dialog').getByRole('button', { name: 'Réinitialiser' }).click()
    await expect(admin.getByText(/Réinitialiser le MFA : Moussa Diallo/)).toBeVisible()
    await admin.context().close()

    const page = await (await browser.newContext()).newPage()
    const errors = watchServerErrors(page)
    await login(page, 'm.diallo')
    await expect(page).toHaveURL(/\/profil$/)
    await expect(page.getByRole('alert').filter({ hasText: 'impose la double authentification' })).toBeVisible()

    // Toute autre page renvoie au profil
    await page.goto('/')
    await expect(page).toHaveURL(/\/profil$/)

    await page.getByRole('button', { name: 'Activer la double authentification' }).click()
    const secret = (await page.locator('.ref.select-all').innerText()).replace(/\s/g, '')
    expect(secret).toMatch(/^[A-Z2-7]{16,}$/)
    await page.getByLabel('Code de vérification').fill('000000')
    await page.getByRole('button', { name: 'Confirmer' }).click()
    await expect(page.locator('#mfa-code-err')).not.toBeEmpty()
    await page.getByLabel('Code de vérification').fill(await totp('m.diallo', secret))
    await page.getByRole('button', { name: 'Confirmer' }).click()
    await expect(page.getByText('Double authentification activée.')).toBeVisible()

    // Le tableau de bord est désormais accessible
    await page.goto('/')
    await expect(page.getByText('Activité récente')).toBeVisible()
    expect(errors).toEqual([])
    await page.context().close()
  })
})
