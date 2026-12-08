import i18n from 'i18next'
import { initReactI18next } from 'react-i18next'
import { fr } from './fr'

export const DEFAULT_LANGUAGE = 'fr'

void i18n.use(initReactI18next).init({
  lng: DEFAULT_LANGUAGE,
  fallbackLng: DEFAULT_LANGUAGE,
  supportedLngs: [DEFAULT_LANGUAGE],
  resources: { fr: { translation: fr } },
  interpolation: { escapeValue: false }, // React échappe déjà
  returnNull: false,
  initAsync: false, // ressources embarquées : traductions disponibles dès l'import, y compris hors React (Zod, lib/)
})

/** Traduction hors composant React (schémas Zod, messages d'erreur de lib/). */
export const t = i18n.t.bind(i18n)

export default i18n
