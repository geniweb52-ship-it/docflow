import { expect, test } from '@playwright/test'
import { login, watchServerErrors } from './helpers'

/**
 * Import par lot (DIG-008) puis relation entre les deux documents importés (GED-004), contre l'API réelle.
 */
const isoDay = (days: number) => new Date(Date.now() + days * 86_400_000).toISOString().slice(0, 10)
const pdf = (name: string) => ({ name, mimeType: 'application/pdf', buffer: Buffer.from(`%PDF-1.7\n% DocFlow E2E ${name} ${Date.now()} ${Math.random()}\n`) })

test('import d’un lot de deux fichiers, clôture, puis relation entre les documents importés', async ({ page }) => {
  const errors = watchServerErrors(page)
  await login(page, 'o.gueye')

  await page.goto('/documents/depot')
  await page.getByLabel('Type documentaire').selectOption({ label: 'Procès-verbal' })
  await page.getByLabel('Date de la réunion').fill(isoDay(-3))
  await page.locator('input[type=file]').setInputFiles([pdf('pv-comite-01.pdf'), pdf('pv-comite-02.pdf')])
  await page.getByLabel('Enregistrer comme lot d’import').check()
  await page.getByRole('button', { name: 'Créer le lot et importer 2 fichiers' }).click()
  await expect(page.getByText('Libellé du lot obligatoire (3 caractères minimum).')).toBeVisible()
  await page.getByLabel('Libellé du lot').fill('PV du comité — carton E2E')
  await page.getByRole('button', { name: 'Créer le lot et importer 2 fichiers' }).click()

  // Page du lot : les deux fichiers sont envoyés et importés
  await expect(page).toHaveURL(/\/documents\/lots\/[0-9a-f-]{36}$/)
  await expect(page.getByRole('heading', { name: /^LOT-\d{4}-\d{4} · PV du comité — carton E2E$/ })).toBeVisible()
  const rows = page.getByRole('table').locator('tbody tr')
  await expect(rows.getByText('Importé', { exact: true })).toHaveCount(2, { timeout: 15_000 })
  const refs = rows.getByRole('link', { name: /^DCS-PV-\d{4}-\d{6}$/ })
  const [first, second] = [(await refs.nth(0).textContent())!.trim(), (await refs.nth(1).textContent())!.trim()]

  await page.getByRole('button', { name: 'Clore le lot' }).click()
  await page.getByRole('dialog').getByRole('button', { name: 'Clore' }).click()
  await expect(page.getByText(/clos : 2 document\(s\) importé\(s\)/)).toBeVisible()
  await expect(page.getByRole('button', { name: 'Clore le lot' })).toBeHidden()

  const lotUrl = page.url()
  await page.goto('/documents/lots')
  await expect(page.getByRole('table').getByText('PV du comité — carton E2E').first()).toBeVisible()

  // Relation : le second PV est rapproché du premier, visible depuis les deux fiches
  await page.goto(lotUrl)
  await page.getByRole('link', { name: second }).click()
  await page.getByRole('tab', { name: /Relations/ }).click()
  await page.getByRole('button', { name: 'Ajouter une relation' }).click()
  await page.getByRole('dialog').getByRole('combobox').selectOption('reponse')
  await page.getByLabel('Document lié (référence ou intitulé)').fill(first.toLowerCase())
  await page.getByRole('dialog').getByRole('button', { name: 'Ajouter' }).click()
  await expect(page.getByText(`Relation avec ${first} ajoutée.`)).toBeVisible()
  await expect(page.getByText('Réponse à', { exact: true })).toBeVisible()

  await page.getByRole('link', { name: first }).click()
  await page.getByRole('tab', { name: /Relations/ }).click()
  await expect(page.getByText('A pour réponse')).toBeVisible()
  await page.getByRole('button', { name: `Retirer la relation avec ${second}` }).click()
  await page.getByRole('dialog').getByRole('button', { name: 'Retirer' }).click()
  await expect(page.getByText('Aucune relation déclarée.')).toBeVisible()
  expect(errors).toEqual([])
})
