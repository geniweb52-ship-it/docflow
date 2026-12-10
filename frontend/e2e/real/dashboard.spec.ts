import { expect, test } from '@playwright/test'
import { login, logout, watchServerErrors } from './helpers'

/**
 * Tableau de bord et tâches contre l'API réelle : indicateurs et répartition calculés dans le périmètre
 * de l'utilisateur, tâches selon ses droits (demandes de prêt de DemoLoanSeeder, proposition de DemoDisposalSeeder).
 */
test('le tableau de bord et les tâches suivent le périmètre et les droits', async ({ page }) => {
  const errors = watchServerErrors(page)

  // Agent des achats : seul son service apparaît, aucune validation de prêt à faire
  await login(page, 'f.sarr')
  await page.goto('/')
  const kpis = page.getByLabel('Indicateurs clés')
  await expect(kpis.getByText('Boîtes archivées')).toBeVisible()
  const services = page.getByRole('list', { name: 'Répartition par service' }).getByRole('listitem')
  await expect(services).toHaveCount(1)
  await expect(services.first()).toContainText('Achats')
  await expect(page.getByText('Demandes de prêt à valider')).toHaveCount(0)
  await page.goto('/taches')
  await expect(page.getByText('Rien ne vous attend pour le moment.')).toBeVisible()

  // Responsable des archives : demandes de prêt et proposition d'élimination de l'archiviste
  await logout(page)
  await login(page, 'a.ndiaye', { mfa: true })
  await page.goto('/')
  await expect(page.getByRole('region', { name: 'Tâches en attente' }).getByText('Demandes de prêt à valider')).toBeVisible()
  expect(await page.getByRole('list', { name: 'Répartition par service' }).getByRole('listitem').count()).toBeGreaterThan(1)
  await page.goto('/taches')
  await expect(page.getByRole('heading', { name: 'Demandes de prêt à examiner' })).toBeVisible()
  const disposals = page.getByRole('region', { name: 'Éliminations à valider' })
  await expect(disposals.getByText('Proposition d’élimination — 10 boîtes échues')).toBeVisible()
  await expect(disposals.getByText(/1re validation requise/)).toBeVisible()
  expect(errors).toEqual([])
})
