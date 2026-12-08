import { expect, test } from '@playwright/test'
import { fillCredentials, login, logout, totp, watchServerErrors } from './helpers'

test.describe('Connexion (API réelle)', () => {
  test('mot de passe erroné : message générique, sans indiquer quel champ est faux', async ({ page }) => {
    await page.goto('/login')
    await fillCredentials(page, 'o.gueye', 'mauvais-mot-de-passe')
    await expect(page.getByRole('alert')).toBeVisible()
    const generic = await page.getByRole('alert').innerText()

    await fillCredentials(page, 'compte.inconnu', 'mauvais-mot-de-passe')
    await expect(page.getByRole('alert')).toHaveText(generic)
    await expect(page).toHaveURL(/\/login/)
  })

  test('compte sans MFA : connexion, tableau de bord, puis déconnexion', async ({ page }) => {
    const errors = watchServerErrors(page)
    await login(page, 'o.gueye')
    await expect(page.getByRole('heading', { level: 1 })).toBeVisible()
    await expect(page.getByText('Activité récente')).toBeVisible()
    await logout(page)

    // La session est bien fermée côté serveur
    await page.goto('/profil')
    await expect(page).toHaveURL(/\/login\?next=%2Fprofil/)
    expect(errors).toEqual([])
  })

  test('compte avec MFA : code erroné refusé, code valide accepté, retour à la page demandée', async ({ page }) => {
    await page.goto('/audit')
    await expect(page).toHaveURL(/\/login\?next=%2Faudit/)
    await fillCredentials(page, 'p.sow')
    await page.getByLabel('Code de vérification').fill('000000')
    await page.getByRole('button', { name: 'Vérifier' }).click()
    await expect(page.getByRole('alert')).toContainText('Code invalide')

    await page.getByLabel('Code de vérification').fill(await totp('p.sow'))
    await page.getByRole('button', { name: 'Vérifier' }).click()
    await expect(page).toHaveURL(/\/audit$/)
    await expect(page.getByRole('table')).toBeVisible()
  })

  test('le menu suit les permissions renvoyées par /me', async ({ page }) => {
    await login(page, 'a.ndour', { mfa: true })
    const nav = page.getByRole('navigation', { name: 'Navigation principale' })
    await expect(nav.getByRole('link', { name: 'Administration' })).toBeVisible()
    await expect(nav.getByRole('link', { name: 'Journal d’audit' })).toBeVisible()
    // Administratrice fonctionnelle : aucun accès métier
    await expect(nav.getByRole('link', { name: 'Tous les documents' })).toHaveCount(0)
  })
})
