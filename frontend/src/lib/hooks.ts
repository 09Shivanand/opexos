import { useMutation, useQuery, useQueryClient, type QueryKey } from '@tanstack/react-query'
import { api, ApiError, type Envelope } from './api'
import { toast } from '@/components/ui/toast'

type Query = Record<string, string | number | boolean | null | undefined>

/** GET an API resource; returns the envelope `data`. */
export function useApi<T>(path: string | null, query?: Query, opts: { enabled?: boolean; refetchInterval?: number | false | ((query: { state: { data?: T } }) => number | false); key?: QueryKey } = {}) {
  return useQuery({
    queryKey: opts.key ?? [path, query ?? {}],
    queryFn: async () => (await api.get<T>(path as string, query)).data,
    enabled: path !== null && (opts.enabled ?? true),
    refetchInterval: opts.refetchInterval,
  })
}

/** GET returning the whole envelope (lists with meta). */
export function useApiPage<T>(path: string | null, query?: Query, opts: { enabled?: boolean } = {}) {
  return useQuery({
    queryKey: [path, query ?? {}, 'page'],
    queryFn: async () => api.get<T>(path as string, query),
    enabled: path !== null && (opts.enabled ?? true),
  })
}

type Method = 'post' | 'put' | 'patch' | 'delete'

/**
 * Mutation with success toast and cache invalidation. `invalidate` lists query-key prefixes
 * (API paths) to refresh; by default everything is refreshed, which is cheap at this scale.
 */
export function useApiMutation<TBody = unknown, TResult = unknown>(
  method: Method,
  path: string | ((body: TBody) => string),
  opts: { success?: string | ((r: Envelope<TResult>) => string | null); invalidate?: string[]; onSuccess?: (r: Envelope<TResult>, body: TBody) => void; silentErrors?: boolean } = {},
) {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async (body: TBody) => {
      const p = typeof path === 'function' ? path(body) : path
      if (method === 'delete') return api.delete<TResult>(p)
      return api[method]<TResult>(p, (body ?? {}) as unknown)
    },
    onSuccess: async (r, body) => {
      const msg = typeof opts.success === 'function' ? opts.success(r) : opts.success ?? r.message
      if (msg) toast.success(msg)
      if (opts.invalidate) {
        await Promise.all(opts.invalidate.map((prefix) => qc.invalidateQueries({ predicate: (q) => typeof q.queryKey[0] === 'string' && (q.queryKey[0] as string).startsWith(prefix) })))
      } else {
        await qc.invalidateQueries()
      }
      opts.onSuccess?.(r, body)
    },
    onError: (e) => {
      if (!opts.silentErrors) toast.error(e instanceof ApiError ? e.message : 'Something went wrong.')
    },
  })
}

export function errorMessage(e: unknown): string {
  return e instanceof ApiError ? e.message : e instanceof Error ? e.message : 'Something went wrong.'
}
