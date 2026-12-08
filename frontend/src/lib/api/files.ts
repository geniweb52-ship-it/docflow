import { t } from '@/i18n'
import { API_BASE, buildUrl, ensureCsrfCookie, UNAUTHENTICATED_EVENT } from './client'
import { ApiError } from './errors'

type Query = Parameters<typeof buildUrl>[1]

function xsrf(): string | null {
  const m = document.cookie.split('; ').find((c) => c.startsWith('XSRF-TOKEN='))
  return m ? decodeURIComponent(m.slice(11)) : null
}

function filenameFrom(res: Response, fallback: string): string {
  const cd = res.headers.get('Content-Disposition') ?? ''
  const m = /filename\*?=(?:UTF-8'')?"?([^";]+)"?/i.exec(cd)
  return m?.[1] ? decodeURIComponent(m[1]) : fallback
}

function saveBlob(blob: Blob, filename: string) {
  const url = URL.createObjectURL(blob)
  const a = document.createElement('a')
  a.href = url
  a.download = filename
  document.body.append(a)
  a.click()
  a.remove()
  setTimeout(() => URL.revokeObjectURL(url), 10_000)
}

/** Télécharge une ressource de l'API (export, étiquettes, bordereau) en passant par la session. */
export async function downloadFile(
  path: string,
  opts: { query?: Query; method?: 'GET' | 'POST'; body?: unknown; filename: string; open?: boolean },
): Promise<void> {
  const headers: Record<string, string> = { 'X-Requested-With': 'XMLHttpRequest' }
  if (opts.method === 'POST') {
    await ensureCsrfCookie()
    const token = xsrf()
    if (token) headers['X-XSRF-TOKEN'] = token
    headers['Content-Type'] = 'application/json'
  }
  const res = await fetch(buildUrl(path, opts.query), {
    method: opts.method ?? 'GET',
    headers,
    credentials: 'include',
    body: opts.body ? JSON.stringify(opts.body) : undefined,
  })
  if (!res.ok) {
    if (res.status === 401) window.dispatchEvent(new CustomEvent(UNAUTHENTICATED_EVENT))
    throw new ApiError({ title: res.statusText || t('errors.generic'), status: res.status })
  }
  const blob = await res.blob()
  if (opts.open) {
    const url = URL.createObjectURL(blob)
    window.open(url, '_blank', 'noopener')
    setTimeout(() => URL.revokeObjectURL(url), 60_000)
  } else {
    saveBlob(blob, filenameFrom(res, opts.filename))
  }
}

export interface UploadHandle<T> {
  promise: Promise<T>
  abort: () => void
}

function xhrSend<T>(method: string, path: string, body: XMLHttpRequestBodyInit, onProgress?: (loaded: number) => void, signal?: AbortSignal) {
  return new Promise<T>((resolve, reject) => {
    const xhr = new XMLHttpRequest()
    xhr.open(method, API_BASE + path)
    xhr.withCredentials = true
    xhr.setRequestHeader('Accept', 'application/json')
    xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest')
    const token = xsrf()
    if (token) xhr.setRequestHeader('X-XSRF-TOKEN', token)
    xhr.upload.onprogress = (e) => onProgress?.(e.loaded)
    xhr.onload = () => {
      let data: unknown = null
      try {
        data = xhr.responseText ? JSON.parse(xhr.responseText) : null
      } catch {
        /* réponse vide */
      }
      if (xhr.status >= 200 && xhr.status < 300) resolve(data as T)
      else {
        if (xhr.status === 401) window.dispatchEvent(new CustomEvent(UNAUTHENTICATED_EVENT))
        const p = (data ?? {}) as { title?: string; detail?: string; errors?: Record<string, string[]> }
        reject(new ApiError({ title: p.title ?? t('errors.generic'), status: xhr.status, detail: p.detail, errors: p.errors }))
      }
    }
    xhr.onerror = () => reject(new ApiError({ title: t('errors.network'), status: 0 }))
    signal?.addEventListener('abort', () => xhr.abort())
    xhr.onabort = () => reject(new DOMException(t('errors.uploadAborted'), 'AbortError'))
    xhr.send(body)
  })
}

/**
 * Envoi d'un fichier avec progression (CDC §4.3 FileDropzone).
 * Au-delà de `chunkSize`, le fichier part par morceaux : POST /uploads, PUT /uploads/{id}/chunks/{n},
 * puis le formulaire final référence `upload_id`.
 */
export function uploadFile<T>(
  path: string,
  file: File,
  fields: Record<string, string>,
  opts: { chunkSize: number; onProgress: (pct: number) => void },
): UploadHandle<T> {
  const controller = new AbortController()
  const promise = (async () => {
    await ensureCsrfCookie()
    const form = new FormData()
    for (const [k, v] of Object.entries(fields)) form.append(k, v)

    if (file.size <= opts.chunkSize) {
      form.append('file', file)
      return xhrSend<T>('POST', path, form, (l) => opts.onProgress(Math.round((l / file.size) * 100)), controller.signal)
    }

    const init = await xhrSend<{ data: { id: string } }>(
      'POST',
      '/uploads',
      JSON.stringify({ filename: file.name, size: file.size }),
      undefined,
      controller.signal,
    )
    const total = Math.ceil(file.size / opts.chunkSize)
    for (let i = 0; i < total; i++) {
      const chunk = file.slice(i * opts.chunkSize, (i + 1) * opts.chunkSize)
      await xhrSend('PUT', `/uploads/${init.data.id}/chunks/${i}`, chunk, (l) =>
        opts.onProgress(Math.round(((i * opts.chunkSize + l) / file.size) * 100)),
        controller.signal,
      )
    }
    form.append('upload_id', init.data.id)
    form.append('original_name', file.name)
    return xhrSend<T>('POST', path, form, undefined, controller.signal)
  })()
  return { promise, abort: () => controller.abort() }
}
