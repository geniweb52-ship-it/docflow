import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { render, screen } from '@testing-library/react'
import { describe, expect, it } from 'vitest'
import { PermissionGate } from '@/components/PermissionGate'
import { meQuery } from '@/features/auth/api'
import type { Me } from '@/lib/api/types'

function renderWith(permissions: Me['permissions'], ui: React.ReactNode) {
  const client = new QueryClient()
  client.setQueryData(meQuery.queryKey, { permissions } as Me)
  return render(<QueryClientProvider client={client}>{ui}</QueryClientProvider>)
}

describe('PermissionGate', () => {
  it('affiche le contenu si la permission est présente', () => {
    renderWith(['loan.approve'], <PermissionGate permission="loan.approve">Valider</PermissionGate>)
    expect(screen.getByText('Valider')).toBeInTheDocument()
  })
  it('masque le contenu sinon', () => {
    renderWith(['loan.request'], <PermissionGate permission="loan.approve">Valider</PermissionGate>)
    expect(screen.queryByText('Valider')).not.toBeInTheDocument()
  })
})
