import { expect, test } from '@playwright/test'
import { login, watchServerErrors } from './helpers'

/**
 * Inventaire par zone (PHY-007) contre l'API réelle : ouverture, scans, clôture.
 * Données : DemoInventorySeeder (zone A clôturée, zone B en cours) ; la campagne porte ici sur la zone C.
 */
test('campagne d’inventaire : ouverture, scans conforme et inconnu, clôture', async ({ page }) => {
  const errors = watchServerErrors(page)
  await login(page, 'o.gueye')
  await page.goto('/archives/inventaires')
  await expect(page.getByRole('heading', { name: 'Campagnes d’inventaire' })).toBeVisible()

  // Zone B déjà en cours : refus sous le champ
  await page.getByRole('button', { name: 'Nouvelle campagne' }).click()
  const dialog = page.getByRole('dialog')
  await dialog.getByLabel('Zone').selectOption('B')
  await dialog.getByRole('button', { name: 'Ouvrir la campagne' }).click()
  await expect(dialog.getByText('Une campagne est déjà en cours sur cette zone.')).toBeVisible()

  await dialog.getByLabel('Zone').selectOption('C')
  await dialog.getByRole('button', { name: 'Ouvrir la campagne' }).click()
  await expect(page.getByText(/Campagne INV-\d{4}-\d{2} ouverte : \d+ boîtes attendues\./)).toBeVisible()
  await expect(page.getByRole('heading', { name: /INV-\d{4}-\d{2} · Zone C/ })).toBeVisible()

  // Une boîte attendue, scannée sans tablette : conforme
  await page.getByRole('tab', { name: /Non encore scannées/ }).click()
  const code = (await page.getByRole('table').locator('tbody tr').first().locator('td').first().textContent())!.trim()
  await page.getByLabel('Code de la boîte').fill(code)
  await page.getByRole('button', { name: 'Enregistrer' }).click()
  await expect(page.locator('p[role=status]')).toHaveText(`${code} — conforme, à sa place.`)

  // Code absent du référentiel : écart immédiat
  await page.getByLabel('Code de la boîte').fill('BOX-Z99-T9-0001')
  await page.getByRole('button', { name: 'Enregistrer' }).click()
  await expect(page.locator('p[role=status]')).toHaveText('BOX-Z99-T9-0001 — code inconnu du référentiel.')
  await page.getByRole('tab', { name: /Écarts/ }).click()
  await expect(page.getByRole('table').getByText('BOX-Z99-T9-0001')).toBeVisible()

  await page.getByRole('button', { name: 'Clôturer' }).click()
  await page.locator('#confirm-reason').fill('Fin du récolement de la zone C')
  await page.getByRole('dialog').getByRole('button', { name: 'Clôturer la campagne' }).click()
  await expect(page.getByText(/Campagne clôturée : \d+ écart\(s\) au rapport\./)).toBeVisible()
  await expect(page.getByText('Clôturée', { exact: true })).toBeVisible()
  expect(errors).toEqual([])
})
