import { defineConfig, devices } from '@playwright/test'
import { fileURLToPath } from 'node:url'
import { E2E_API_PORT, E2E_DATABASE, E2E_PORT, PHP } from './e2e/real/env'

/**
 * Parcours E2E contre l'API Laravel (npm run e2e) : le frontend n'a pas d'API simulée.
 *
 * - Base dédiée `docflow_e2e`, remise à zéro avant chaque passage (global-setup) : la base de dev n'est jamais touchée.
 * - API sur le port 8001 (serveur PHP intégré), frontend Vite sur 5198 : ni l'un ni l'autre ne gênent les serveurs de dev.
 * - Un seul worker : les tests partagent la base et les limiteurs de débit.
 *
 * Prérequis : PHP 8.4 (variable PHP_BINARY si `php` n'est pas la bonne version) et PostgreSQL avec la base `docflow_e2e`
 * et les extensions ltree, pg_trgm et unaccent (voir backend/README.md).
 */
const backend = fileURLToPath(new URL('../backend', import.meta.url))

export default defineConfig({
  testDir: './e2e/real',
  workers: 1,
  fullyParallel: false,
  forbidOnly: !!process.env.CI,
  retries: 0,
  reporter: 'list',
  timeout: 90_000,
  // Le serveur PHP intégré sert une requête à la fois (Windows) : marge d'attente large
  expect: { timeout: 20_000 },
  globalSetup: './e2e/real/global-setup.ts',
  use: {
    baseURL: `http://localhost:${E2E_PORT}`,
    locale: 'fr-FR',
    timezoneId: 'Africa/Dakar',
    trace: 'retain-on-failure',
    screenshot: 'only-on-failure',
    ...devices['Desktop Chrome'],
  },
  webServer: [
    {
      // Serveur PHP intégré plutôt que `artisan serve`, pour que les variables ci-dessous priment sur backend/.env
      command: `"${PHP}" -d opcache.enable_cli=1 -S 127.0.0.1:${E2E_API_PORT} ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php`,
      cwd: `${backend}/public`,
      url: `http://127.0.0.1:${E2E_API_PORT}/up`,
      reuseExistingServer: false,
      timeout: 60_000,
      // Le serveur PHP intégré journalise chaque connexion sur stderr
      stderr: 'ignore',
      env: {
        DB_DATABASE: E2E_DATABASE,
        SANCTUM_STATEFUL_DOMAINS: `localhost:${E2E_PORT}`,
        DOCFLOW_PASSWORD_CHECK_BREACHES: 'false',
        DOCFLOW_AV_DRIVER: 'none',
        // Jamais de vrai courriel pendant les tests : les invitations sont écrites dans le journal
        MAIL_MAILER: 'log',
        // Un robot enchaîne bien plus de 60 appels par minute avec le même compte
        DOCFLOW_API_RATE_PER_MINUTE: '1000',
        DOCFLOW_FRONTEND_URL: `http://localhost:${E2E_PORT}`,
        APP_URL: `http://localhost:${E2E_PORT}`,
      },
    },
    {
      command: `npx vite --port ${E2E_PORT} --strictPort --bypass-lock`,
      url: `http://localhost:${E2E_PORT}`,
      reuseExistingServer: false,
      timeout: 120_000,
      env: { VITE_API_TARGET: `http://127.0.0.1:${E2E_API_PORT}` },
    },
  ],
})
