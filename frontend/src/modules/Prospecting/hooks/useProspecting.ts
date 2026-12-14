import {useEffect, useRef} from 'react';
import {keepPreviousData, useMutation, useQuery, useQueryClient} from '@tanstack/react-query';
import {useAuth} from '@/auth/useAuth.ts';
import {
  getCompany,
  getProspectingStatus,
  listCompanies,
  listRuns,
  startTask,
  updateCompany
} from '@/modules/Prospecting/api/prospectingApi.ts';
import {
  type CompanyFilters,
  type CompanyPatch,
  isActive,
  type ProspectingRun
} from '@/modules/Prospecting/domain/company.ts';

export const companyKey = (id: number) => ['prospecting', 'company', id] as const;

const keys = {
  status: ['prospecting', 'status'] as const,
  runs: ['prospecting', 'runs'] as const,
  lists: ['prospecting', 'companies'] as const,
  detail: companyKey
};

export function useProspectingStatus() {
  const {token} = useAuth();

  return useQuery({
    queryKey: keys.status,
    queryFn: ({signal}) => getProspectingStatus(token, signal),
    enabled: token !== null
  });
}

export function useCompanies(filters: CompanyFilters, enabled: boolean) {
  const {token} = useAuth();

  return useQuery({
    queryKey: [...keys.lists, filters],
    queryFn: ({signal}) => listCompanies(token, filters, signal),
    enabled: enabled && token !== null,
    placeholderData: keepPreviousData
  });
}

export function useCompany(id: number) {
  const {token} = useAuth();

  return useQuery({
    queryKey: keys.detail(id),
    queryFn: ({signal}) => getCompany(token, id, signal),
    enabled: token !== null
  });
}

export function useUpdateCompany(id: number) {
  const {token} = useAuth();
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: (patch: CompanyPatch) => updateCompany(token, id, patch),
    onSuccess: (data) => {
      queryClient.setQueryData(keys.detail(id), {company: data.company});

      return queryClient.invalidateQueries({queryKey: keys.lists});
    }
  });
}

/** Dernière tâche d'un type. Tant qu'elle attend ou s'exécute, l'état est redemandé ; à la fin, la liste est rechargée. */
export function useTask(type: ProspectingRun['type'], enabled: boolean) {
  const {token} = useAuth();
  const queryClient = useQueryClient();
  const runs = useQuery({
    queryKey: keys.runs,
    queryFn: ({signal}) => listRuns(token, signal),
    enabled: enabled && token !== null,
    refetchInterval: (query) => (query.state.data?.items.some(isActive) ? 3000 : false)
  });
  const start = useMutation({
    mutationFn: () => startTask(token, type),
    onSettled: () => queryClient.invalidateQueries({queryKey: keys.runs})
  });
  const latest = runs.data?.items.find((run) => run.type === type);
  const wasActive = useRef(false);

  useEffect(() => {
    if (wasActive.current && !isActive(latest)) {
      void queryClient.invalidateQueries({queryKey: keys.lists});
      // Les fiches déjà ouvertes peuvent avoir changé (score, trajet).
      void queryClient.invalidateQueries({queryKey: ['prospecting', 'company']});
    }

    wasActive.current = isActive(latest);
  }, [latest, queryClient]);

  return {latest, start};
}
