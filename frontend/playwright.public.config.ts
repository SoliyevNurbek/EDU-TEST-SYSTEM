import base from './playwright.config'

/**
 * E2E against an already running deployment (no local dev servers), e.g.:
 *   E2E_BASE_URL=https://site E2E_API_URL=https://site/api/v1 \
 *   E2E_SUPERADMIN_LOGIN=... E2E_SUPERADMIN_PASSWORD=... npx playwright test -c playwright.public.config.ts
 * The target database needs the local sample data (LocalSampleSeeder): use a copy, never real data.
 */
export default { ...base, webServer: undefined }
