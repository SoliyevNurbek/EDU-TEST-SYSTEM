import { z } from 'zod/mini'
import { uz } from 'zod/locales'

/**
 * zod/mini (tree-shakable, ~9 KB gzip instead of ~30 KB for classic zod) with
 * Uzbek default messages for checks that do not pass their own text.
 */
z.config(uz())

export { z }

export type { ZodMiniType as ZodType } from 'zod/mini'
