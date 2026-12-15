import {useMutation, useQuery, useQueryClient} from '@tanstack/react-query';
import {useAuth} from '@/auth/useAuth.ts';
import {getOutreach, listOutreach} from '@/modules/Prospecting/api/outreachApi.ts';
import type {OutreachResult} from '@/modules/Prospecting/domain/outreach.ts';

const key = (id: number) => ['prospecting', 'outreach', id] as const;

export function useOutreachList(enabled: boolean) {
  const {token} = useAuth();

  return useQuery({
    queryKey: ['prospecting', 'outreach-list'],
    queryFn: ({signal}) => listOutreach(token, signal),
    enabled: enabled && token !== null
  });
}

export function useOutreach(id: number) {
  const {token} = useAuth();

  return useQuery({
    queryKey: key(id),
    queryFn: ({signal}) => getOutreach(token, id, signal),
    enabled: token !== null
  });
}

/** Écriture sur une démarche : la réponse remplace la fiche, les listes sont rechargées. */
export function useOutreachAction<T>(id: number, action: (token: string | null, input: T) => Promise<OutreachResult>) {
  const {token} = useAuth();
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: (input: T) => action(token, input),
    onSuccess: (result) => {
      queryClient.setQueryData(key(id), {outreach: result.outreach});
      void queryClient.invalidateQueries({queryKey: ['prospecting', 'outreach-list']});

      return queryClient.invalidateQueries({queryKey: ['prospecting', 'company', result.outreach.company.id]});
    }
  });
}
