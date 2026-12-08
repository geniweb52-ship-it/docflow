import { readFile } from 'node:fs/promises'
import { expect, test } from '@playwright/test'
import { login, watchServerErrors } from './helpers'

test.describe('Recherche (API réelle)', () => {
  test('plein texte filtrée par droits, facettes et ouverture d’un dossier physique', async ({ page }) => {
    const errors = watchServerErrors(page)
    await login(page, 'f.sarr')
    await page.goto('/recherche')
    await page.getByLabel('Termes recherchés').fill('contrat')
    await page.getByLabel('Termes recherchés').press('Enter')
    await expect(page).toHaveURL(/q=contrat/)
    const results = page.getByRole('main').getByRole('article')
    await expect(results.first()).toContainText(/contrat/i)

    // Un agent des Achats (niveau interne) ne voit, dans les facettes comme dans les compteurs, que son service et son niveau (SRH-003)
    const services = page.getByRole('group', { name: 'Service producteur' }).getByRole('checkbox')
    await expect(services).toHaveCount(1)
    await expect(services.first()).toHaveAccessibleName(/^Achats \d+$/)
    await expect(page.getByRole('group', { name: 'Confidentialité' }).getByRole('checkbox', { name: /Confidentiel|Secret/ })).toHaveCount(0)

    // Support papier : seuls les dossiers physiques, localisés dans le magasin
    await page.getByRole('group', { name: 'Support' }).getByRole('checkbox', { name: /^Papier/ }).click()
    await expect(page).toHaveURL(/support=papier/)
    await expect(results.first()).toContainText('Dossier physique')
    await expect(results.first()).toContainText(/Papier · .+ › BOX-/)
    await results.first().getByRole('link').click()
    await expect(page).toHaveURL(/\/archives\/dossiers\/[0-9a-f-]{36}/)
    expect(errors).toEqual([])
  })

  test('l’export CSV reprend toutes les facettes cochées', async ({ page }) => {
    const errors = watchServerErrors(page)
    await login(page, 'a.ndiaye', { mfa: true }) // responsable des archives : search.use et export.run
    await page.goto('/recherche?q=contrat')
    const types = page.getByRole('group', { name: 'Type' })
    // Cases pilotées par l'URL : leur état change après la navigation, d'où click() puis l'attente sur l'URL
    await types.getByRole('checkbox', { name: /^Contrat \d+$/ }).click()
    await expect(page).toHaveURL(/type=CTR/)
    await types.getByRole('checkbox', { name: /^Dossier physique/ }).click()
    await expect(page).toHaveURL(/type=CTR&type=dossier_physique|type=dossier_physique&type=CTR/)

    const download = page.waitForEvent('download')
    await page.getByRole('button', { name: 'Exporter' }).click()
    await page.getByRole('button', { name: 'CSV (.csv)' }).click()
    const file = await download
    expect(file.suggestedFilename()).toBe('recherche.csv')
    const csv = await readFile((await file.path())!, 'utf8')
    expect(csv).toContain('Type;Référence;Intitulé;Service;Date;Support')
    expect(csv).toMatch(/^Contrat;DCS-CTR-/m)
    expect(csv).toMatch(/^"?Dossier physique"?;/m)
    expect(errors).toEqual([])
  })
})
