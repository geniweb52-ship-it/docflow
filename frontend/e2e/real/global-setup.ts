import { execFileSync } from 'node:child_process'
import { fileURLToPath } from 'node:url'
import { E2E_DATABASE, PHP } from './env'

/** Remet la base E2E à zéro : schéma, référentiels, rôles et comptes de démonstration. Vide aussi les limiteurs de débit (cache en base). */
export default function globalSetup() {
  const backend = fileURLToPath(new URL('../../../backend', import.meta.url))
  execFileSync(PHP, ['artisan', 'migrate:fresh', '--seed', '--force', '--no-interaction'], {
    cwd: backend,
    env: { ...process.env, DB_DATABASE: E2E_DATABASE },
    stdio: 'pipe',
  })
}
