import { expect, test, type Page } from '@playwright/test'
import { login, logout, watchServerErrors } from './helpers'

/**
 * Prêts (PHY-006) contre l'API réelle : demande, validation côté client, approbation, remise et retour.
 * Données : archives de démonstration ; DemoLoanSeeder occupe quelques dossiers d'Achats et de Comptabilité.
 */

const isoDay = (days: number) => new Date(Date.now() + days * 86_400_000).toISOString().slice(0, 10)

/** Ouvre le premier dossier de la boîte de rang `nth` dans l'ordre donné et renvoie sa référence. */
async function openFolder(page: Page, sort: string, nth = 0): Promise<string> {
  await page.goto(`/archives/boites?sort=${sort}`)
  await page.getByRole('table').getByRole('link', { name: /^BOX-/ }).nth(nth).click()
  const folderLink = page.getByRole('region', { name: 'Dossiers contenus' }).getByRole('link', { name: /^DCS-DOS-/ }).last()
  const folderRef = (await folderLink.textContent())!.trim()
  await folderLink.click()
  // La page de la boîte a aussi un bouton « Demander un prêt » : attendre la fiche du dossier (fil d'Ariane)
  await expect(page.getByRole('navigation', { name: 'Fil d’Ariane' }).getByText(folderRef, { exact: true })).toBeVisible()
  return folderRef
}

test.describe('Prêts (API réelle)', () => {
  test('fiche dossier : demande de prêt validée côté client puis envoyée', async ({ page }) => {
    const errors = watchServerErrors(page)
    await login(page, 'a.ndiaye', { mfa: true })
    await openFolder(page, 'reference')
    await page.getByRole('button', { name: 'Demander un prêt' }).click()
    const dialog = page.getByRole('dialog')
    await dialog.getByRole('button', { name: 'Envoyer la demande' }).click()
    await expect(dialog.getByText(/au moins 5 caractères/)).toBeVisible()
    await expect(dialog.getByText('Date obligatoire.')).toBeVisible()
    await dialog.getByLabel('Motif de la demande').fill('Contrôle du marché 2019')
    await dialog.getByLabel('Retour prévu le').fill(isoDay(14))
    await dialog.getByRole('button', { name: 'Envoyer la demande' }).click()
    await expect(dialog.getByRole('status')).toHaveText(/envoyée au responsable des archives/)
    expect(errors).toEqual([])
  })

  test('prêt d’un dossier : demande par un agent, puis validation, remise et retour', async ({ page }) => {
    const errors = watchServerErrors(page)

    // L'agent des Achats demande le prêt d'un dossier de son service
    await login(page, 'f.sarr')
    await openFolder(page, '-reference')
    await page.getByRole('button', { name: 'Demander un prêt' }).click()
    const dialog = page.getByRole('dialog')
    await dialog.getByLabel('Motif de la demande').fill('Contrôle du marché fournisseur')
    await dialog.getByLabel('Retour prévu le').fill(isoDay(14))
    await dialog.getByRole('button', { name: 'Envoyer la demande' }).click()
    const reference = (await dialog.getByRole('status').locator('.ref').textContent())!.trim()
    expect(reference).toMatch(/^PRT-\d{4}-\d{4}$/)
    await page.keyboard.press('Escape')

    // Le responsable des archives valide (il ne pourrait pas valider sa propre demande)
    await logout(page)
    await login(page, 'a.ndiaye', { mfa: true })
    await page.goto(`/archives/prets?tab=demandes&q=${encodeURIComponent(reference)}`)
    const row = page.getByRole('row', { name: new RegExp(reference) })
    await row.getByRole('button', { name: 'Approuver' }).click()
    await page.getByRole('dialog').getByRole('button', { name: 'Approuver' }).click()
    await expect(page.getByText(`Prêt ${reference} approuvé.`)).toBeVisible()

    // Un prêt approuvé reste dans les demandes jusqu'à sa remise
    await row.getByRole('button', { name: 'Remettre' }).click()
    await page.getByRole('dialog').getByRole('button', { name: 'Remettre' }).click()
    await expect(page.getByText(`Prêt ${reference} remis à l’emprunteur.`)).toBeVisible()

    await page.goto(`/archives/prets?tab=en_cours&q=${encodeURIComponent(reference)}`)
    await row.getByRole('button', { name: 'Enregistrer le retour' }).click()
    const ret = page.getByRole('dialog')
    await ret.getByLabel('État au retour').selectOption('Incomplet')
    await ret.getByRole('button', { name: 'Enregistrer le retour' }).click()
    await expect(ret.getByText(/Décrivez le problème constaté/)).toBeVisible()
    await ret.getByLabel(/Observation/).fill('Une pièce manque : avenant n° 2')
    await ret.getByRole('button', { name: 'Enregistrer le retour' }).click()
    await expect(page.getByText(`Prêt ${reference} retourné.`)).toBeVisible()
    expect(errors).toEqual([])
  })
})
