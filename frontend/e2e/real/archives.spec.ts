import { expect, test, type Page } from '@playwright/test'
import { login, watchServerErrors } from './helpers'

/**
 * Archives physiques contre l'API réelle : emplacements, boîtes, dossiers, scan.
 * Données : Store et archives de démonstration (DemoLocationSeeder, DemoArchiveSeeder).
 */

/** Référence de la première boîte de la liste visible par l'utilisateur connecté. */
async function firstBoxReference(page: Page): Promise<string> {
  await page.goto('/archives/boites')
  return (await page.getByRole('table').getByRole('link', { name: /^BOX-/ }).first().textContent())!.trim()
}

test.describe('Archives physiques (API réelle)', () => {
  test('emplacements : ajout d’un rayonnage puis modification de son libellé', async ({ page }) => {
    const errors = watchServerErrors(page)
    await login(page, 'o.gueye')
    await page.goto('/archives/emplacements')
    await expect(page.getByRole('tree', { name: 'Emplacements' })).toBeVisible()

    // La première zone est sélectionnée par défaut
    await page.getByRole('button', { name: 'Ajouter : rayonnage' }).click()
    const dialog = page.getByRole('dialog')
    await dialog.getByLabel('Libellé').fill('R21')
    await dialog.getByLabel('Code unique (imprimé sur l’étiquette)').fill('a-r21')
    await dialog.getByRole('button', { name: 'Enregistrer' }).click()
    await expect(page.getByText('Rayonnage A-R21 créé(e).')).toBeVisible()

    // Le nouveau rayonnage est sélectionné : modification de son libellé
    await expect(page.getByRole('heading', { name: 'Rayonnage · R21' })).toBeVisible()
    await page.getByRole('button', { name: 'Modifier' }).click()
    await dialog.getByLabel('Libellé').fill('R21 bis')
    await dialog.getByRole('button', { name: 'Enregistrer' }).click()
    await expect(page.getByText('Emplacement mis à jour.')).toBeVisible()
    await expect(page.getByRole('heading', { name: 'Rayonnage · R21 bis' })).toBeVisible()

    // Code déjà pris : erreur de l'API sous le champ
    await page.getByRole('tree').getByRole('button', { name: /^Zone A\b/ }).click()
    await page.getByRole('button', { name: 'Ajouter : rayonnage' }).click()
    await dialog.getByLabel('Libellé').fill('R22')
    await dialog.getByLabel('Code unique (imprimé sur l’étiquette)').fill('A-R21')
    await dialog.getByRole('button', { name: 'Enregistrer' }).click()
    await expect(dialog.getByText('Ce code existe déjà.')).toBeVisible()
    expect(errors).toEqual([])
  })

  test('liste des boîtes : un agent ne voit que les boîtes de son service, sans création', async ({ page }) => {
    await login(page, 'f.sarr')
    await page.goto('/archives/boites')
    const rows = page.getByRole('table').getByRole('row')
    await expect(rows.nth(1)).toBeVisible()
    const services = await rows.evaluateAll((trs) => trs.slice(1).map((tr) => tr.querySelectorAll('td')[3]?.textContent?.trim()))
    expect(new Set(services)).toEqual(new Set(['Achats']))
    await expect(page.getByRole('button', { name: /Nouvelle boîte/ })).toHaveCount(0)
  })

  test('création d’une boîte, ajout d’un dossier et ouverture du dossier', async ({ page }) => {
    const errors = watchServerErrors(page)
    await login(page, 'o.gueye')
    await page.goto('/archives/boites')
    await page.getByRole('button', { name: 'Nouvelle boîte' }).click()
    const dialog = page.getByRole('dialog')

    // Validation côté client avant tout appel
    await dialog.getByRole('button', { name: 'Créer la boîte' }).click()
    await expect(dialog.getByText('L’intitulé doit comporter au moins 5 caractères.')).toBeVisible()
    await expect(dialog.getByText('Choisissez une tablette.')).toBeVisible()

    await dialog.getByLabel('Intitulé').fill('Marchés publics — exercice 2025')
    await dialog.getByLabel('Service producteur').selectOption({ label: 'Achats' })
    await dialog.getByLabel('Typologie').fill('Marchés et avenants')
    await dialog.getByLabel('Date de début').fill('2025-01-01')
    await dialog.getByLabel('Date de fin').fill('2025-12-31')
    await dialog.getByLabel('Code de la tablette').fill('C-R18-T1')
    await dialog.getByLabel('Code de la tablette').press('Enter')
    await expect(dialog.getByText(/Tablette choisie/)).toBeVisible()
    await dialog.getByRole('button', { name: 'Créer la boîte' }).click()

    await expect(page).toHaveURL(/\/archives\/boites\/[^/]+$/)
    await expect(page.getByRole('heading', { name: 'Marchés publics — exercice 2025' })).toBeVisible()
    const reference = (await page.locator('header .ref').first().textContent())!.trim()
    expect(reference).toMatch(/^BOX-C18-T1-\d{4}$/)
    // Le QR code est servi par l'API (image chargée, pas seulement la balise)
    const qr = page.getByRole('img', { name: `QR code de ${reference}` })
    await expect(qr).toBeVisible()
    await expect.poll(() => qr.evaluate((img: HTMLImageElement) => img.naturalWidth)).toBeGreaterThan(0)

    // Impression en lot depuis la liste : planche PDF générée par l'API
    await page.goto(`/archives/boites?q=${encodeURIComponent(reference)}`)
    await page.getByRole('row', { name: new RegExp(reference) }).getByRole('checkbox').check()
    const sheet = page.waitForResponse((r) => r.url().endsWith('/api/v1/labels/batch'))
    const popup = page.waitForEvent('popup')
    await page.getByRole('button', { name: 'Imprimer 1 étiquette' }).click()
    expect((await sheet).headers()['content-type']).toBe('application/pdf')
    await popup
    await expect(page.getByText('Planche de 1 étiquette(s) générée.')).toBeVisible()
    await page.getByRole('table').getByRole('link', { name: reference }).click()

    await page.getByRole('button', { name: 'Ajouter un dossier' }).click()
    await dialog.getByLabel('Intitulé').fill('Avenants du marché')
    await dialog.getByLabel('Dates (ex. 01–12/2019)').fill('01–06/2025')
    await dialog.getByRole('button', { name: 'Ajouter' }).click()
    await expect(page.getByText(/^Dossier DCS-DOS-\d{4}-\d{6} ajouté\.$/)).toBeVisible()

    const folders = page.getByRole('region', { name: 'Dossiers contenus' })
    await folders.getByRole('link', { name: /^DCS-DOS-/ }).click()
    await expect(page.getByRole('heading', { name: 'Avenants du marché' })).toBeVisible()
    await expect(page.getByText('Zone C › R18 › T1', { exact: false }).first()).toBeVisible()
    expect(errors).toEqual([])
  })

  test('scan : un code de boîte ouvre sa fiche, un code hors périmètre est refusé', async ({ page }) => {
    await login(page, 'o.gueye')
    const reference = await firstBoxReference(page)

    await page.goto(`/scan/${encodeURIComponent(reference.toLowerCase())}`)
    await expect(page).toHaveURL(/\/archives\/boites\/[^/]+$/)
    await expect(page.locator('header .ref').first()).toHaveText(reference)

    // Même message qu'un code hors périmètre : l'existence d'une boîte n'est jamais révélée
    await page.goto('/scan/BOX-INCONNUE-0000')
    await expect(page.getByRole('alert')).toHaveText('Accès non autorisé.')
  })
})
