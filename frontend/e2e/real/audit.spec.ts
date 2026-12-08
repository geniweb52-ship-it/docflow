import { readFile } from 'node:fs/promises'
import { expect, test } from '@playwright/test'
import { fillCredentials, login, watchServerErrors } from './helpers'

test.describe('Journal d’audit (API réelle)', () => {
  test('les connexions sont tracées, filtrables, et la chaîne est intègre', async ({ page }) => {
    const errors = watchServerErrors(page)
    // Un échec de connexion, pour avoir un évènement à filtrer
    await page.goto('/login')
    await fillCredentials(page, 'f.sarr', 'mauvais-mot-de-passe')
    await expect(page.getByRole('alert')).toBeVisible()

    await login(page, 'p.sow', { mfa: true })
    await page.goto('/audit')
    const table = page.getByRole('table')
    await expect(table.getByRole('row').nth(1)).toBeVisible()

    await page.getByLabel('Résultat').selectOption('echec')
    await expect(page).toHaveURL(/result=echec/)
    await expect(table.getByText('f.sarr').first()).toBeVisible()
    await expect(table.getByText('p.sow')).toHaveCount(0)

    // Export CSV : mêmes filtres que la liste (seuls les échecs)
    const download = page.waitForEvent('download')
    await page.getByRole('button', { name: 'Exporter' }).click()
    await page.getByRole('button', { name: 'CSV (.csv)' }).click()
    const file = await download
    expect(file.suggestedFilename()).toBe('journal-audit.csv')
    const csv = await readFile((await file.path())!, 'utf8')
    expect(csv).toContain('Date;Utilisateur;Action')
    expect(csv).toMatch(/;f.sarr;"?Échec de connexion"?;/)
    expect(csv).not.toContain(';p.sow;')
    await expect(page.getByText('Export terminé. Cet export est lui-même tracé.')).toBeVisible()

    await page.getByLabel('Utilisateur').selectOption('p.sow')
    await expect(table.getByText('f.sarr')).toHaveCount(0)

    await page.getByRole('button', { name: 'Vérifier l’intégrité' }).click()
    await expect(page.getByText(/Chaîne d’audit intègre — \d+ évènements vérifiés/)).toBeVisible()
    expect(errors).toEqual([])
  })

  test('un compte sans audit.view ne voit pas le journal', async ({ page }) => {
    await login(page, 'o.gueye')
    await page.goto('/audit')
    await expect(page.getByRole('table')).toHaveCount(0)
    await expect(page.getByRole('alert')).toBeVisible()
  })
})
