import { useTranslation } from 'react-i18next'
import { Link } from 'react-router'

export default function NotFoundPage() {
  const { t } = useTranslation()
  return (
    <div className="py-24 text-center">
      <p className="text-sm text-ink-3">{t('notFound.code')}</p>
      <h1 className="mt-2 text-title font-semibold tracking-[-0.02em]">{t('notFound.title')}</h1>
      <Link to="/" className="mt-6 inline-block text-brand hover:underline">
        {t('notFound.back')}
      </Link>
    </div>
  )
}
