import 'i18next'
import type { fr } from './fr'

/** Clés de traduction vérifiées à la compilation : t('nav.boxes') est contrôlé, t('nav.boxs') ne compile pas. */
declare module 'i18next' {
  interface CustomTypeOptions {
    defaultNS: 'translation'
    resources: { translation: typeof fr }
  }
}
