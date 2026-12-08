import js from '@eslint/js'
import globals from 'globals'
import reactHooks from 'eslint-plugin-react-hooks'
import tseslint from 'typescript-eslint'
import i18next from 'eslint-plugin-i18next'

export default tseslint.config(
  { ignores: ['dist'] },
  {
    files: ['**/*.{ts,tsx}'],
    extends: [js.configs.recommended, ...tseslint.configs.recommended],
    languageOptions: { ecmaVersion: 2022, globals: globals.browser },
    plugins: { 'react-hooks': reactHooks },
    rules: {
      ...reactHooks.configs.recommended.rules,
      // Règle 6.5 du cahier des charges : pas de HTML brut injecté
      '@typescript-eslint/no-unused-vars': ['error', { argsIgnorePattern: '^_', varsIgnorePattern: '^_', ignoreRestSiblings: true }],
      'no-restricted-syntax': [
        'error',
        { selector: "JSXAttribute[name.name='dangerouslySetInnerHTML']", message: 'Interdit (CDC §6.5).' },
      ],
    },
  },
  // i18n (CDC §2) : aucun texte affiché en dur dans le socle partagé ; passer par t() et i18n/fr.ts.
  // Les écrans de features/* restent en français tant qu'une seconde langue n'est pas demandée.
  {
    files: ['src/app/**/*.tsx', 'src/components/**/*.tsx', 'src/lib/**/*.{ts,tsx}'],
    plugins: { i18next },
    rules: {
      'i18next/no-literal-string': [
        'error',
        {
          mode: 'jsx-only',
          // Arguments techniques (noms de champs RHF, clés de traduction), pas du texte affiché
          callees: { exclude: ['i18n(ext)?', 't', 'tr', 'require', 'addEventListener', 'removeEventListener', 'postMessage', 'getElementById', 'dispatch', 'commit', 'includes', 'indexOf', 'endsWith', 'startsWith', 'register', 'watch', 'setValue', 'setError', 'querySelector', 'closest'] },
          'jsx-attributes': { include: ['aria-label', 'title', 'placeholder', 'alt', 'label', 'description', 'confirmLabel', 'emptyMessage', 'caption'] },
        },
      ],
    },
  },
  // Playwright nomme `use` le rappel de ses fixtures : ce n'est pas un hook React
  { files: ['e2e/**/*.ts'], languageOptions: { globals: globals.node }, rules: { 'react-hooks/rules-of-hooks': 'off' } },
)
