import { devices, expect, test } from '@playwright/test'
import { login, watchServerErrors } from './helpers'

/** Déplacement par scan depuis un smartphone (CDC §4.1, PHY-005), contre l'API réelle : douchette ou saisie manuelle. */
test.use({ ...devices['Pixel 7'] })

test('déplacement d’une boîte par scan, visible dans sa fiche et le registre', async ({ page }) => {
  const errors = watchServerErrors(page)
  await login(page, 'o.gueye')

  // Deux boîtes réelles : l'une à déplacer, l'autre pour vérifier le refus d'une étiquette de boîte comme destination
  await page.goto('/archives/boites?sort=reference')
  const links = page.getByRole('table').getByRole('link', { name: /^BOX-/ })
  await expect(links.nth(1)).toBeVisible()
  const [box, otherBox] = (await links.allTextContents()).map((t) => t.trim())

  await page.goto('/archives/mouvements/scan')
  await expect(page.getByText('Visez l’étiquette de la boîte à déplacer')).toBeVisible()

  // Douchette USB : rafale de touches (moins de 60 ms entre deux) terminée par Entrée, focus hors champ.
  // Émise en une fois dans la page : keyboard.type peut espacer les touches au-delà du seuil sur une machine chargée.
  await page.locator('body').click({ position: { x: 5, y: 200 } })
  await page.evaluate((code) => {
    for (const key of [...code, 'Enter']) window.dispatchEvent(new KeyboardEvent('keydown', { key }))
  }, box!)
  await expect(page.getByText(box!)).toBeVisible()

  await page.getByRole('button', { name: 'Saisir le code' }).click()
  await page.getByLabel('Code de la tablette').fill(otherBox!)
  await page.getByRole('dialog').getByRole('button', { name: 'Valider' }).click()
  await expect(page.getByRole('alert')).toBeVisible()

  await page.getByRole('button', { name: 'Saisir le code' }).click()
  await page.getByLabel('Code de la tablette').fill('LOC-D-R20-T4')
  await page.getByRole('dialog').getByRole('button', { name: 'Valider' }).click()
  await page.getByLabel('Motif du déplacement').selectOption('Réorganisation du Store')
  await page.getByRole('button', { name: 'Valider', exact: true }).click()
  await expect(page.getByRole('status')).toContainText('déplacée vers')

  await page.getByRole('button', { name: 'Voir la fiche' }).click()
  await expect(page.getByText(/→ Zone D › R20 › T4 · motif : réorganisation du store/i).first()).toBeVisible()

  await page.goto('/archives/mouvements')
  await expect(page.getByRole('row', { name: new RegExp(box!) })).toContainText('Zone D › R20 › T4')
  expect(errors).toEqual([])
})
