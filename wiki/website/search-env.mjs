import { loadEnv } from 'vite'

/**
 * Read the Algolia settings from the environment or from the .env file of this folder.
 */
// The environment wins over the file, which is how the deploy passes them.
export const searchEnv = () => loadEnv('production', import.meta.dirname, 'ALGOLIA_')
