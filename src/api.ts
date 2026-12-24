import { http, queryClient } from '@pterodactyl/sdk';
import { useQuery } from '@tanstack/react-query';

export type State = 'ready' | 'off' | 'making' | 'changing' | 'waiting' | 'problem' | 'going';

export interface Name {
    id: number;
    shown: string;
    host: string;
    /** What people type, with the port where they need it. */
    join: string;
    /** Null: the main address, whichever that is. */
    allocation: number | null;
    address: string | null;
    state: State;
    problem: 'no_address' | 'taken' | 'owner' | null;
}

export interface Offer {
    id: number;
    name: string;
    shown: string;
    /** Names this server may still have. Null: no limit. */
    left: number | null;
    min: number;
    max: number;
    international: boolean;
}

export interface Allocation {
    id: number;
    address: string;
    main: boolean;
}

export interface Overview {
    names: Name[];
    domains: Offer[];
    reachable: boolean;
    kind: { id: string; name: string; finds_port: boolean; port: number | null };
    allocations: Allocation[];
    can: { create: boolean; update: boolean; delete: boolean };
}

const base = (uuid: string) => `/api/client/servers/${uuid}/extensions/subdomains`;
const key = (uuid: string) => ['subdomains', uuid];

export const useOverview = (uuid: string) =>
    useQuery({
        queryKey: key(uuid),
        queryFn: async () => (await http.get<Overview>(base(uuid))).data,
        // Names the provider has not taken yet change by themselves.
        refetchInterval: ({ state }) => {
            const states = state.data?.names.map((name) => name.state) ?? [];
            return states.some((one) => one === 'making' || one === 'changing' || one === 'going') ? 2500 : states.includes('waiting') ? 10_000 : false;
        },
    });

export const useAnswers = (uuid: string, name: Name) =>
    useQuery({
        queryKey: [...key(uuid), 'answers', name.id, name.address],
        queryFn: async () => (await http.get<{ answers: 'yes' | 'not_yet' | 'late' | 'unknown' }>(`${base(uuid)}/${name.id}/answers`)).data.answers,
        enabled: name.state === 'ready',
        refetchInterval: ({ state }) => (state.data === 'not_yet' ? 10_000 : false),
        retry: false,
    });

export const useFree = (uuid: string, domain: number | undefined, name: string) =>
    useQuery({
        queryKey: [...key(uuid), 'free', domain, name],
        queryFn: async ({ signal }) => (await http.get<{ free: boolean | null; host: string }>(`${base(uuid)}/free`, { params: { domain, name }, signal })).data,
        enabled: domain !== undefined && name !== '',
        retry: false,
        staleTime: 15_000,
    });

export const refresh = (uuid: string) => queryClient.invalidateQueries({ queryKey: key(uuid) });
/** What the panel answered is on the card at once, before the list is asked for again. */
const put = (uuid: string, name: Name) =>
    queryClient.setQueryData<Overview>(key(uuid), (old) => old && { ...old, names: old.names.some((one) => one.id === name.id) ? old.names.map((one) => (one.id === name.id ? name : one)) : [...old.names, name] });
export const create = async (uuid: string, body: { domain: number; name: string; allocation: number | null }) => put(uuid, (await http.post<Name>(base(uuid), body)).data);
export const move = async (uuid: string, id: number, allocation: number | null) => put(uuid, (await http.patch<Name>(`${base(uuid)}/${id}`, { allocation })).data);
export const remove = async (uuid: string, id: number) => {
    await http.delete(`${base(uuid)}/${id}`);
    queryClient.setQueryData<Overview>(key(uuid), (old) => old && { ...old, names: old.names.map((one) => (one.id === id ? { ...one, state: 'going' as const } : one)) });
};
