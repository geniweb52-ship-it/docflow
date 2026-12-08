import { expect, test } from '@playwright/test'
import { login, watchServerErrors } from './helpers'

test.describe('Administration des comptes (API réelle)', () => {
  test('liste filtrée, création, changement de droits motivé, suspension et réactivation', async ({ page }) => {
    const errors = watchServerErrors(page)
    await login(page, 'admin', { mfa: true })
    await page.goto('/admin/utilisateurs')

    const table = page.getByRole('table').first()
    await expect(table.getByText('Awa Ndiaye')).toBeVisible()
    await expect(page.getByRole('table').nth(1)).toBeVisible() // matrice des rôles

    // Filtre par rôle : seuls les agents restent
    await page.getByLabel('Rôle', { exact: true }).selectOption('agent')
    await expect(table.getByText('Fatou Sarr')).toBeVisible()
    await expect(table.getByText('Awa Ndiaye')).toHaveCount(0)
    await page.getByLabel('Rôle', { exact: true }).selectOption('')

    // Création : le compte est invité
    await page.getByRole('button', { name: /Nouvel utilisateur/ }).click()
    const dialog = page.getByRole('dialog')
    await dialog.getByLabel('Nom complet').fill('Ibrahima Faye')
    await dialog.getByLabel('Identifiant').fill('i.faye')
    await dialog.getByLabel('Courriel').fill('i.faye@dcs.example')
    await dialog.getByLabel('Service').selectOption({ label: 'Achats' })
    await dialog.getByRole('checkbox', { name: /^Agent/ }).check()
    await dialog.getByRole('button', { name: 'Créer et inviter' }).click()
    await expect(page.getByText('Invitation envoyée à i.faye@dcs.example.')).toBeVisible()
    const row = table.getByRole('row').filter({ hasText: 'Ibrahima Faye' })
    await expect(row).toContainText(/invit/i)

    // Identifiant déjà pris : erreur de l'API sur le champ
    await page.getByRole('button', { name: /Nouvel utilisateur/ }).click()
    await dialog.getByLabel('Nom complet').fill('Ibrahima Faye bis')
    await dialog.getByLabel('Identifiant').fill('i.faye')
    await dialog.getByLabel('Courriel').fill('autre@dcs.example')
    await dialog.getByLabel('Service').selectOption({ label: 'Achats' })
    await dialog.getByRole('checkbox', { name: /^Agent/ }).check()
    await dialog.getByRole('button', { name: 'Créer et inviter' }).click()
    await expect(dialog.locator('#u-username-err')).not.toBeEmpty()
    await dialog.getByRole('button', { name: 'Annuler' }).click()

    // Changement de droits : le motif est exigé
    await page.getByRole('button', { name: 'Modifier Ibrahima Faye' }).click()
    await dialog.getByRole('checkbox', { name: /^Archiviste/ }).check()
    await dialog.getByLabel('Motif du changement de droits').fill('Renfort au service archives')
    await dialog.getByRole('button', { name: 'Enregistrer' }).click()
    await expect(page.getByText('Compte de Ibrahima Faye mis à jour.')).toBeVisible()
    await expect(row).toContainText('Archiviste')

    // Suspension puis réactivation d'un compte actif
    await page.getByRole('button', { name: 'Suspendre Ousmane Gueye' }).click()
    await page.getByRole('dialog').getByLabel('Motif').fill('Départ en congé longue durée')
    await page.getByRole('dialog').getByRole('button', { name: 'Suspendre' }).click()
    await expect(page.getByText('Suspendre le compte : Ousmane Gueye.')).toBeVisible()
    await page.getByRole('button', { name: 'Réactiver Ousmane Gueye' }).click()
    await page.getByRole('dialog').getByLabel('Motif').fill('Retour de congé')
    await page.getByRole('dialog').getByRole('button', { name: 'Réactiver' }).click()
    await expect(page.getByText('Réactiver le compte : Ousmane Gueye.')).toBeVisible()

    // Son propre compte ne peut pas être suspendu
    await expect(page.getByRole('button', { name: /Suspendre Administrat/ })).toBeDisabled()
    expect(errors).toEqual([])
  })
})

test.describe('Référentiels (API réelle)', () => {
  test('création de service, de type documentaire et de rubrique, erreurs de l’API sous les champs', async ({ page }) => {
    const errors = watchServerErrors(page)
    await login(page, 'admin', { mfa: true })
    const dialog = page.getByRole('dialog')

    // Services : code déjà pris (erreur 422 de l'API), puis création
    await page.goto('/admin/referentiels?tab=services')
    await page.getByRole('button', { name: /Nouveau service/ }).click()
    await dialog.getByLabel('Code').fill('ach')
    await dialog.getByLabel('Nom').fill('Achats bis')
    await dialog.getByLabel('Direction').fill('Direction administrative et financière')
    await dialog.getByRole('button', { name: 'Créer' }).click()
    await expect(dialog.getByText('Ce code existe déjà.')).toBeVisible()
    await dialog.getByLabel('Code').fill('LOG')
    await dialog.getByLabel('Nom').fill('Logistique')
    await dialog.getByRole('button', { name: 'Créer' }).click()
    await expect(page.getByText('Service LOG créé.')).toBeVisible()
    await expect(page.getByRole('row').filter({ hasText: 'Logistique' })).toBeVisible()

    // Types documentaires : règle de conservation et métadonnée obligatoire
    await page.getByRole('tab', { name: 'Types documentaires' }).click()
    await page.getByRole('button', { name: /Nouveau type/ }).click()
    await dialog.getByLabel('Code').fill('NDF')
    await dialog.getByLabel('Libellé', { exact: true }).fill('Note de frais')
    await dialog.getByLabel('Règle de conservation').selectOption({ index: 1 })
    await dialog.getByRole('button', { name: /Ajouter un champ/ }).click()
    await dialog.getByLabel('Libellé du champ 1').fill('Montant TTC')
    await dialog.getByLabel('Type du champ 1').selectOption('number')
    await dialog.getByRole('button', { name: 'Créer' }).click()
    await expect(page.getByText('Type NDF créé.')).toBeVisible()
    await expect(page.getByRole('row').filter({ hasText: 'Note de frais' })).toContainText('Montant TTC')

    // Plan de classement : le code d'une sous-rubrique doit prolonger celui de sa parente (règle serveur)
    await page.getByRole('tab', { name: 'Plan de classement' }).click()
    await page.getByRole('button', { name: /Nouvelle rubrique/ }).click()
    await dialog.getByLabel('Rubrique parente').selectOption({ label: '3 · Finances et comptabilité' })
    await dialog.getByLabel('Code').fill('4.9')
    await dialog.getByLabel('Libellé').fill('Trésorerie')
    await dialog.getByRole('button', { name: 'Créer' }).click()
    await expect(dialog.getByText('Le code doit être de la forme 3.n.')).toBeVisible()
    await dialog.getByLabel('Code').fill('3.3')
    await dialog.getByRole('button', { name: 'Créer' }).click()
    await expect(page.getByText('Rubrique 3.3 ajoutée.')).toBeVisible()

    expect(errors).toEqual([])
  })

  test('modification tracée d’un service, désactivation de rubrique, règle de conservation avec motif', async ({ page }) => {
    const errors = watchServerErrors(page)
    await login(page, 'admin', { mfa: true })
    const dialog = page.getByRole('dialog')

    // Service : le code est figé, le nom change et l'historique montre l'ancien et le nouveau nom
    await page.goto('/admin/referentiels?tab=services')
    await page.getByRole('button', { name: 'Modifier le service QUA' }).click()
    await dialog.getByLabel('Nom').fill('Qualité et sécurité')
    await dialog.getByRole('button', { name: 'Enregistrer' }).click()
    await expect(page.getByText('Service QUA modifié.')).toBeVisible()
    await page.getByRole('button', { name: 'Historique — le service QUA' }).click()
    await expect(dialog.getByText('Qualité → Qualité et sécurité')).toBeVisible()
    await dialog.getByRole('button', { name: /Fermer/ }).click()

    // Plan de classement : une rubrique désactivée n'est plus proposée comme parente
    await page.getByRole('tab', { name: 'Plan de classement' }).click()
    const leaf = page.getByRole('treeitem').filter({ hasText: '3.3' }).last()
    await leaf.hover()
    await page.getByRole('button', { name: 'Désactiver la rubrique 3.3' }).click()
    await dialog.getByRole('button', { name: 'Désactiver' }).click()
    await expect(page.getByText('Rubrique 3.3 désactivé : il n’est plus proposé à la saisie.')).toBeVisible()
    await page.getByRole('button', { name: /Nouvelle rubrique/ }).click()
    await expect(dialog.getByLabel('Rubrique parente').locator('option', { hasText: '3.3 ·' })).toHaveCount(0)
    await dialog.getByRole('button', { name: 'Annuler' }).click()

    // Règles de conservation : création, puis modification refusée sans motif
    await page.getByRole('tab', { name: 'Règles de conservation' }).click()
    await page.getByRole('button', { name: /Nouvelle règle/ }).click()
    await dialog.getByLabel('Catégorie').fill('Conventions de partenariat')
    await dialog.getByLabel('Durée (années)').fill('10')
    await dialog.getByLabel('Point de départ').fill('Fin de la convention')
    await dialog.getByLabel('Approuvée par').fill('Direction générale')
    await dialog.getByLabel('Date d’approbation').fill('2026-11-30')
    await dialog.getByRole('button', { name: 'Créer' }).click()
    await expect(page.getByText('Règle « Conventions de partenariat » créée.')).toBeVisible()

    await page.getByRole('button', { name: 'Modifier la règle Conventions de partenariat' }).click()
    await dialog.getByLabel('Durée (années)').fill('15')
    await dialog.getByLabel('Date de la nouvelle approbation').fill('2026-12-05')
    await dialog.getByRole('button', { name: 'Enregistrer' }).click()
    await expect(dialog.getByText('Le motif doit comporter au moins 5 caractères.')).toBeVisible()
    await dialog.getByLabel('Motif de la modification').fill('Note de service DG du 05/12/2026')
    await dialog.getByRole('button', { name: 'Enregistrer' }).click()
    await expect(page.getByText('Règle « Conventions de partenariat » modifiée.')).toBeVisible()
    await expect(page.getByRole('row').filter({ hasText: 'Conventions de partenariat' })).toContainText('15 ans')

    expect(errors).toEqual([])
  })
})
