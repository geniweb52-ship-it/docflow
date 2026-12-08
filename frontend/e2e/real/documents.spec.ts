import { expect, test } from '@playwright/test'
import { login, watchServerErrors } from './helpers'

/**
 * Documents numériques contre l'API réelle : dépôt rattaché à un dossier physique, quarantaine,
 * analyse (antivirus « none » en E2E), validation et aperçu par URL signée.
 */
const isoDay = (days: number) => new Date(Date.now() + days * 86_400_000).toISOString().slice(0, 10)

test('dépôt d’un document rattaché à un dossier physique, puis validation', async ({ page }) => {
  const errors = watchServerErrors(page)
  await login(page, 'o.gueye')

  // Un dossier réel du Store
  await page.goto('/archives/boites?sort=reference')
  await page.getByRole('table').getByRole('link', { name: /^BOX-/ }).first().click()
  const folderRef = (await page.getByRole('region', { name: 'Dossiers contenus' }).getByRole('link', { name: /^DCS-DOS-/ }).first().textContent())!.trim()

  await page.goto('/documents/depot')
  await page.getByLabel('Type documentaire').selectOption({ label: 'Procès-verbal' })
  await page.getByLabel('Date de la réunion').fill(isoDay(-3))
  await page.getByLabel('Rattacher à un dossier physique (facultatif)').fill(folderRef)
  await page.getByRole('button', { name: 'Rattacher' }).click()
  await expect(page.getByRole('button', { name: 'Retirer le rattachement' })).toBeVisible()

  await page.locator('input[type=file]').setInputFiles({ name: 'pv-comite-direction.pdf', mimeType: 'application/pdf', buffer: Buffer.from('%PDF-1.7\n% DocFlow E2E\n') })
  await page.getByRole('button', { name: /^Déposer 1 fichier/ }).click()

  const ref = page.getByRole('link', { name: /^DCS-PV-\d{4}-\d{6}$/ })
  await expect(ref).toBeVisible({ timeout: 15_000 })
  await expect(page.getByText('quarantaine')).toBeVisible()
  await ref.click()
  await expect(page).toHaveURL(/\/documents\//)

  // Sorti de quarantaine après l'analyse : brouillon, puis validé
  await expect(page.getByRole('button', { name: 'Valider' })).toBeVisible({ timeout: 15_000 })
  await expect(page.getByText(folderRef).first()).toBeVisible()
  await page.getByRole('button', { name: 'Valider' }).click()
  await expect(page.getByText('Document validé.')).toBeVisible()
  await expect(page.getByRole('button', { name: 'Valider' })).toBeHidden()
  expect(errors).toEqual([])
})

test('un agent ne voit que les documents de son service', async ({ page }) => {
  await login(page, 'f.sarr')
  await page.goto('/documents')
  const rows = page.getByRole('table').locator('tbody tr')
  await expect(rows.first()).toBeVisible()
  // Les documents de démonstration de l'agent des Achats : contrats et courriers, jamais une facture de la Comptabilité
  await expect(page.getByRole('table').getByText('Facture', { exact: true })).toHaveCount(0)
  await expect(page.getByRole('table').getByText('Achats').first()).toBeVisible()
})
