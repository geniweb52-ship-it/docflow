import { expect, test, type Page } from '@playwright/test'
import { login, logout, watchServerErrors } from './helpers'

/**
 * Conservation contre l'API réelle : proposition d'élimination à partir des échéances atteintes,
 * double validation (jamais par l'auteur), bordereau puis constat de destruction.
 * Données : DemoDisposalSeeder (« Élimination — 10 boîtes échues », proposée par o.gueye).
 */
const card = (page: Page, title: string) => page.locator('div').filter({ has: page.getByRole('heading', { name: title }) }).filter({ has: page.getByRole('button') }).last()

async function decide(page: Page, title: string, button: string | RegExp, confirm: string, reason: string) {
  await card(page, title).getByRole('button', { name: button }).click()
  const dialog = page.getByRole('dialog')
  await dialog.getByLabel('Motif').fill(reason)
  await dialog.getByRole('button', { name: confirm }).click()
}

test('proposition d’élimination puis double validation, bordereau et constat', async ({ page }) => {
  const errors = watchServerErrors(page)
  const demo = 'Élimination — 10 boîtes échues'

  // Le responsable propose un élément échu : il ne peut pas valider sa propre proposition
  await login(page, 'a.ndiaye', { mfa: true })
  await page.goto('/conservation?tab=echues')
  const firstRow = page.getByRole('row').filter({ hasNot: page.getByText('Gel juridique') }).filter({ hasNot: page.getByText('En proposition') }).nth(1)
  await firstRow.getByRole('checkbox').check()
  await page.getByRole('button', { name: 'Proposer l’élimination' }).click()
  await page.getByRole('dialog').getByLabel('Intitulé de la proposition').fill('Élimination E2E — lot de test')
  await page.getByRole('dialog').getByRole('button', { name: 'Créer la proposition' }).click()
  await expect(page.getByText(/deux validations sont maintenant requises/)).toBeVisible()
  await expect(card(page, 'Élimination E2E — lot de test').getByRole('button', { name: /^Valider/ })).toBeDisabled()

  // Première validation de la proposition de l'archiviste
  await decide(page, demo, 'Valider (1/2)', 'Valider', 'Délais échus, aucun contentieux.')
  await expect(page.getByText('Votre validation est enregistrée ; une seconde validation est requise.')).toBeVisible()
  await expect(card(page, demo).getByRole('button', { name: /^Valider/ })).toBeDisabled()

  // Seconde validation par un autre responsable, puis constat de la destruction
  await logout(page)
  await login(page, 'admin', { mfa: true })
  await page.goto('/conservation?tab=propositions')
  await decide(page, demo, 'Valider (2/2)', 'Valider', 'Seconde validation conforme.')
  await expect(page.getByText(/PROP-\d{4}-\d{4} validée : le bordereau est disponible\./)).toBeVisible()
  await expect(card(page, demo).getByRole('button', { name: 'Bordereau' })).toBeVisible()

  await decide(page, demo, 'Constater l’élimination', 'Constater', 'Broyage par le prestataire agréé.')
  await expect(page.getByText(/Élimination PROP-\d{4}-\d{4} enregistrée\./)).toBeVisible()
  expect(errors).toEqual([])
})
