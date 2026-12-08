import { QueryClient } from '@tanstack/react-query'
import { isApiError } from '@/lib/api/errors'

export const queryClient = new QueryClient({
  defaultOptions: {
    queries: {
      staleTime: 30_000,
      refetchOnWindowFocus: false,
      // Pas de nouvel essai sur les erreurs « métier » (401, 403, 404, 422)
      retry: (count, error) => (isApiError(error) && error.status < 500 ? false : count < 2),
    },
  },
})
