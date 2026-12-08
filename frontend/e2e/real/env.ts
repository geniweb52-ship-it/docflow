/** Réglages partagés par la configuration Playwright « API réelle » et ses tests. */
export const E2E_PORT = 5198
export const E2E_API_PORT = 8001
export const E2E_DATABASE = process.env.E2E_DATABASE ?? 'docflow_e2e'
export const PHP = process.env.PHP_BINARY ?? 'php'
