import { queryOptions } from '@tanstack/react-query'
import { api } from '@/lib/api/client'
import type { ClassificationNode, ConfidentialityLevel, DocumentType, Service, UploadConfig } from '@/lib/api/types'

const ref = <T,>(key: string, path: string) =>
  queryOptions({
    queryKey: ['ref', key],
    queryFn: ({ signal }) => api.get<{ data: T }>(path, undefined, signal).then((r) => r.data),
    staleTime: 10 * 60_000,
  })

export const servicesQuery = ref<Service[]>('services', '/services')
export const documentTypesQuery = ref<DocumentType[]>('document-types', '/document-types')
export const confidentialityQuery = ref<ConfidentialityLevel[]>('confidentiality', '/confidentiality-levels')
export const classificationQuery = ref<ClassificationNode[]>('classification', '/classification')
export const uploadConfigQuery = ref<UploadConfig>('upload-config', '/uploads/config')
