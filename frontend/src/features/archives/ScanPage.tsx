import { useQuery } from '@tanstack/react-query'
import { ChevronLeft } from 'lucide-react'
import { useState } from 'react'
import { Link, Navigate, useNavigate, useParams } from 'react-router'
import { QrScanner } from '@/components/QrScanner'
import { ErrorState, Loading } from '@/components/QueryState'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { resolveScan, scanHref } from './api'

/** /scan : lecture d'un QR quelconque puis ouverture de la fiche. */
export function ScanPage() {
  const navigate = useNavigate()
  const [code, setCode] = useState('')
  const go = (c: string) => navigate(`/scan/${encodeURIComponent(c.trim())}`)

  return (
    <div className="flex h-dvh flex-col bg-ink text-white">
      <header className="flex items-center justify-between px-4 pt-[max(1rem,env(safe-area-inset-top))] pb-3">
        <Link to="/" className="flex size-11 items-center justify-center rounded-full bg-white/10" aria-label="Retour">
          <ChevronLeft className="size-5" />
        </Link>
        <h1 className="text-lg font-semibold">Scanner un QR</h1>
        <span className="size-11" aria-hidden />
      </header>
      <QrScanner onScan={go} className="min-h-0 flex-1" />
      <form
        className="flex gap-3 rounded-t-3xl bg-paper-surface p-5 pb-[max(1.25rem,env(safe-area-inset-bottom))]"
        onSubmit={(e) => {
          e.preventDefault()
          if (code.trim()) go(code)
        }}
      >
        <Input aria-label="Code" placeholder="Saisir le code" value={code} onChange={(e) => setCode(e.target.value)} className="ref text-ink" />
        <Button type="submit" className="h-11">
          Ouvrir
        </Button>
      </form>
    </div>
  )
}

/** /scan/:code : résout le code (si l'utilisateur a le droit) et redirige vers la fiche (PHY-004). */
export function ScanResolvePage() {
  const { code = '' } = useParams()
  const query = useQuery({ queryKey: ['scan', code], queryFn: () => resolveScan(code), retry: false })
  if (query.isPending) return <Loading label="Ouverture…" />
  if (query.isError) return <ErrorState error={query.error} />
  return <Navigate to={scanHref(query.data)} replace />
}
