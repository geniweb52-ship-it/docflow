import { fireEvent, render, screen, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { describe, expect, it, vi } from 'vitest'
import { ConfirmDialog } from '@/components/ConfirmDialog'
import { DataTable, sortToState, stateToSort, type DataColumn } from '@/components/DataTable'
import { FileDropzone } from '@/components/FileDropzone'
import { QrScanner } from '@/components/QrScanner'
import { BoxStatusBadge, ConfidentialityBadge, LoanStatusBadge } from '@/components/StatusBadge'
import { ApiError } from '@/lib/api/errors'

describe('ConfirmDialog', () => {
  it('exige un motif d’au moins 5 caractères pour une action sensible', async () => {
    const onConfirm = vi.fn()
    render(<ConfirmDialog open onOpenChange={() => {}} title="Refuser" confirmLabel="Refuser la demande" requireReason danger onConfirm={onConfirm} />)
    const user = userEvent.setup()
    await user.click(screen.getByRole('button', { name: 'Refuser la demande' }))
    expect(await screen.findByText(/au moins 5 caractères/)).toBeInTheDocument()
    expect(onConfirm).not.toHaveBeenCalled()
    await user.type(screen.getByLabelText(/motif/i), '  Hors périmètre  ')
    await user.click(screen.getByRole('button', { name: 'Refuser la demande' }))
    expect(onConfirm).toHaveBeenCalledWith('Hors périmètre')
  })

  it('confirme directement sans motif quand il n’est pas requis', async () => {
    const onConfirm = vi.fn()
    render(<ConfirmDialog open onOpenChange={() => {}} title="Approuver" confirmLabel="Approuver" onConfirm={onConfirm} />)
    await userEvent.setup().click(screen.getByRole('button', { name: 'Approuver' }))
    expect(onConfirm).toHaveBeenCalledWith('')
  })
})

type Row = { id: string; reference: string; title: string }
const columns: DataColumn<Row>[] = [
  { id: 'reference', accessorKey: 'reference', header: 'Référence', enableHiding: false },
  { id: 'title', accessorKey: 'title', header: 'Intitulé' },
]

describe('DataTable', () => {
  const rows: Row[] = [
    { id: '1', reference: 'DCS-ARC-2026-000001', title: 'Contrats' },
    { id: '2', reference: 'DCS-ARC-2026-000002', title: 'Factures' },
  ]

  it('convertit le tri au format de l’API', () => {
    expect(sortToState('-created_at')).toEqual([{ id: 'created_at', desc: true }])
    expect(stateToSort([{ id: 'reference', desc: false }])).toBe('reference')
    expect(sortToState('')).toEqual([])
  })

  it('affiche les états chargement, erreur et vide', () => {
    const { rerender } = render(<DataTable id="t1" caption="Test" columns={columns} data={undefined} isPending error={null} />)
    expect(screen.getByRole('status')).toBeInTheDocument()
    rerender(<DataTable id="t1" caption="Test" columns={columns} data={undefined} isPending={false} error={new ApiError({ title: 'x', status: 403 })} />)
    expect(screen.getByText(/Accès non autorisé/)).toBeInTheDocument()
    rerender(<DataTable id="t1" caption="Test" columns={columns} data={[]} isPending={false} error={null} emptyMessage="Aucune boîte." />)
    expect(screen.getByText('Aucune boîte.')).toBeInTheDocument()
  })

  it('demande le tri au serveur au clic sur un en-tête', async () => {
    const onSortChange = vi.fn()
    render(<DataTable id="t2" caption="Test" columns={columns} data={rows} isPending={false} error={null} sort="reference" onSortChange={onSortChange} />)
    expect(screen.getAllByRole('row')).toHaveLength(3)
    await userEvent.setup().click(within(screen.getByRole('table')).getByRole('button', { name: /Référence/ }))
    expect(onSortChange).toHaveBeenCalledWith('-reference')
  })

  it('remonte la sélection des lignes', async () => {
    const onSelectionChange = vi.fn()
    render(<DataTable id="t3" caption="Test" columns={columns} data={rows} isPending={false} error={null} selectable selection={{}} onSelectionChange={onSelectionChange} />)
    const boxes = screen.getAllByRole('checkbox')
    await userEvent.setup().click(boxes[1]!)
    expect(onSelectionChange).toHaveBeenCalledWith({ '1': true })
  })
})

describe('FileDropzone', () => {
  it('trie les fichiers acceptés et refusés avant tout envoi', () => {
    const onFiles = vi.fn()
    const { container } = render(<FileDropzone allowedExtensions={['pdf', 'jpg']} maxSize={1024} onFiles={onFiles} />)
    const input = container.querySelector('input[type=file]')!
    const ok = new File(['%PDF'], 'contrat.pdf', { type: 'application/pdf' })
    const exe = new File(['MZ'], 'virus.exe')
    const big = new File([new Uint8Array(2048)], 'scan.jpg')
    const empty = new File([], 'vide.pdf')
    fireEvent.change(input, { target: { files: [ok, exe, big, empty] } })
    const [accepted, rejected] = onFiles.mock.calls[0]!
    expect(accepted.map((f: File) => f.name)).toEqual(['contrat.pdf'])
    expect(rejected).toEqual([
      { name: 'virus.exe', reason: 'format .exe non autorisé' },
      { name: 'scan.jpg', reason: expect.stringMatching(/^dépasse/) },
      { name: 'vide.pdf', reason: 'fichier vide' },
    ])
  })
})

describe('QrScanner', () => {
  const typeFast = (text: string) => {
    for (const ch of text) fireEvent.keyDown(window, { key: ch })
    fireEvent.keyDown(window, { key: 'Enter' })
  }

  it('reconnaît une douchette USB (saisie clavier rapide + Entrée)', async () => {
    const onScan = vi.fn()
    render(<QrScanner onScan={onScan} />)
    expect(await screen.findByText(/Caméra indisponible/)).toBeInTheDocument()
    typeFast('DCS-ARC-2026-000123')
    expect(onScan).toHaveBeenCalledWith('DCS-ARC-2026-000123')
  })

  it('ignore la saisie en pause, les codes trop courts et la frappe dans un champ', () => {
    const onScan = vi.fn()
    const { rerender } = render(
      <>
        <input aria-label="champ" />
        <QrScanner onScan={onScan} paused />
      </>,
    )
    typeFast('DCS-ARC-2026-000123')
    rerender(
      <>
        <input aria-label="champ" />
        <QrScanner onScan={onScan} />
      </>,
    )
    typeFast('AB')
    const field = screen.getByLabelText('champ')
    for (const ch of 'DCS-ARC-2026-000124') fireEvent.keyDown(field, { key: ch })
    fireEvent.keyDown(field, { key: 'Enter' })
    expect(onScan).not.toHaveBeenCalled()
  })
})

describe('badges de statut', () => {
  it('affiche des libellés fixes, et le code brut pour un statut inconnu', () => {
    render(
      <>
        <BoxStatusBadge status="prete" />
        <LoanStatusBadge status="en_retard" />
        <LoanStatusBadge status={'archive_externe' as never} />
        <ConfidentialityBadge level="interne" />
        <ConfidentialityBadge level="secret" />
      </>,
    )
    expect(screen.getByText('Prêtée')).toBeInTheDocument()
    expect(screen.getByText('En retard')).toBeInTheDocument()
    expect(screen.getByText('archive_externe')).toBeInTheDocument()
    expect(screen.queryByText('Interne')).not.toBeInTheDocument()
    expect(screen.getByText('Secret')).toBeInTheDocument()
  })
})
