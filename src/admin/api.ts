import { http, queryClient } from '@pterodactyl/sdk';
import { keepPreviousData, useQuery } from '@tanstack/react-query';
import type { State } from '../api';

export interface Rules {
    open: boolean;
    limit: number;
    min: number;
    max: number;
    international: boolean;
    pattern: string;
    ready: boolean;
    blocked: string[];
    ttl: number;
    eggs: number[];
    nodes: number[];
    targets: Record<string, string>;
    suspended: boolean;
}

export interface Domain {
    id: number;
    name: string;
    shown: string;
    provider: string;
    zone: string;
    note: 'pending' | 'locked' | 'elsewhere' | null;
    /** The shortest time the provider lets others remember a record. */
    least: number;
    /** What was filled in and is no secret. */
    keys: Record<string, string>;
    rules: Rules;
    problem: string | null;
    said: string | null;
    going: boolean;
    comparing: boolean;
    checked: string | null;
    names: number;
    troubled: number;
}

export interface Provider {
    id: string;
    name: string;
    fields: { id: string; secret: boolean }[];
}

export interface Setup {
    /** What we have at the providers, how much of it is being removed, and what stands in the way. */
    away: { records: number; names: number; going: number; stuck: { domain: string; problem: string; said: string | null; names: number }[] };
    domains: Domain[];
    providers: Provider[];
    eggs: { id: number; name: string; finds_port: boolean }[];
    nodes: { id: number; name: string; lacks_address: boolean }[];
    ready: string[];
    /** Records of tests that may still be at a provider. */
    trials: Trial[];
}

export interface Trial {
    id: number;
    host: string;
    provider: string;
    problem: string;
    said: string | null;
}

export interface Step {
    id: 'find' | 'read' | 'write' | 'remove';
    ok: boolean;
    problem: string | null;
    said: string | null;
}

export interface AnyName {
    id: number;
    shown: string;
    host: string;
    state: State;
    problem: string | null;
    said: string | null;
    due: string | null;
    server: string;
    server_id: number | null;
    user: string | null;
    user_id: number | null;
    address: string | null;
    made: string | null;
}

export interface Access {
    provider: string;
    name: string;
    keys: Record<string, string>;
}

const base = '/api/admin/extensions/subdomains';

export const useSetup = () =>
    useQuery({
        queryKey: ['subdomains-admin', 'setup'],
        queryFn: async () => (await http.get<Setup>(base)).data,
        refetchInterval: ({ state }) => (state.data && (state.data.away.going > 0 || state.data.domains.some((one) => one.going || one.comparing) || state.data.trials.some((one) => one.problem === 'trying')) ? 2500 : false),
    });

export const useNames = (search: string, domain: number | null, troubled: boolean, page: number) =>
    useQuery({
        queryKey: ['subdomains-admin', 'names', search, domain, troubled, page],
        queryFn: async ({ signal }) => (await http.get<{ total: number; page: number; pages: number; names: AnyName[] }>(`${base}/names`, { params: { search: search || undefined, domain: domain ?? undefined, troubled: troubled ? 1 : undefined, page }, signal })).data,
        placeholderData: keepPreviousData,
        refetchInterval: ({ state }) => (state.data?.names.some((one) => ['making', 'changing', 'going'].includes(one.state)) ? 2500 : false),
    });

export const refresh = () => queryClient.invalidateQueries({ queryKey: ['subdomains-admin'] });
export interface Tested {
    steps: Step[];
    note: Domain['note'];
    left: string | null;
}
/** The test runs in the queue. We ask until it is done, for a minute and a half at most. */
export const test = async (access: Access, domain?: number): Promise<Tested> => {
    const { id } = (await http.post<{ id: string }>(`${base}/test`, { ...access, domain })).data;
    for (const end = Date.now() + 90_000; Date.now() < end; ) {
        await new Promise((done) => setTimeout(done, 900));
        const { data } = await http.get<Tested | { steps: null }>(`${base}/test/${id}`);
        if (data.steps) return data;
    }
    throw { response: { data: { reason: 'queue' } } };
};
export const addDomain = async (access: Access) => (await http.post<Domain>(`${base}/domains`, access)).data;
export const changeDomain = async (id: number, body: Partial<Access> & { rules?: Rules }) => (await http.patch<Domain>(`${base}/domains/${id}`, body)).data;
export const deleteDomain = async (id: number, leave: boolean) => (await http.delete<{ later: boolean }>(`${base}/domains/${id}`, { params: { leave: leave ? 1 : 0 } })).data;
export const takeAway = async () => (await http.post<Setup['away']>(`${base}/away`)).data;
export const compare = async (id: number) => void (await http.post(`${base}/domains/${id}/compare`));
export const again = async (id: number) => void (await http.post(`${base}/names/${id}/again`));
export const claim = async (id: number, ours: boolean) => void (await http.post(`${base}/names/${id}/claim`, { ours }));
export const clearTrial = async (id: number) => void (await http.post(`${base}/trials/${id}/again`));
export const forgetTrial = async (id: number) => void (await http.delete(`${base}/trials/${id}`));
export const removeName = async (id: number, leave: boolean) => (await http.delete<{ later: boolean }>(`${base}/names/${id}`, { params: { leave: leave ? 1 : 0 } })).data;
