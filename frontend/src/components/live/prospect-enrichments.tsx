"use client";

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { apiRequest } from "@/lib/api";
import { useAuth } from "@/lib/auth-context";
import { FormError, dateTime, title } from "./shared";

type Enrichment = { id: string; provider_key: string; status: string; result: { valid?: boolean; mobile?: boolean; line_type?: string; technologies?: { name: string; tag: string; confidence: number | null }[]; emails?: { email: string; source_url: string; confidence: number | null }[]; observation?: string } | null; error_code: string | null; source_url: string | null; retrieved_at: string | null; expires_at: string | null };
const providers = [{ key: "twilio", name: "Check mobile" }, { key: "builtwith", name: "Check website technology" }, { key: "hunter", name: "Find business email" }];

export function ProspectEnrichments({ businessId }: { businessId: string }) {
  const auth = useAuth();
  const client = useQueryClient();
  const query = useQuery({ queryKey: ["business-enrichments", businessId], queryFn: ({ signal }) => apiRequest<{ data: Enrichment[] }>(`/businesses/${businessId}/enrichments`, { signal }), refetchInterval: (result) => result.state.data?.data.some((row) => ["queued", "running"].includes(row.status)) ? 5000 : false });
  const run = useMutation({ mutationFn: (provider: string) => apiRequest(`/businesses/${businessId}/enrichments/${provider}`, { method: "POST" }), onSuccess: async () => { await client.invalidateQueries({ queryKey: ["business-enrichments", businessId] }); } });
  return <section className="card"><div className="ch"><div><h2>Provider enrichment</h2><p className="sub">Dated mobile and domain checks. Results do not automatically verify a contact or create an opportunity.</p></div></div>
    {auth.user?.role === "admin" && <div className="mt-3 flex flex-wrap gap-2">{providers.map((provider) => <button className="btn sm" key={provider.key} disabled={run.isPending || query.isPending} onClick={() => run.mutate(provider.key)}>{provider.name}</button>)}</div>}
    <FormError error={run.error} />
    {query.isPending ? <p className="none">Loading checks…</p> : query.error ? <p className="none" role="alert">Could not load provider checks. <button className="link" onClick={() => void query.refetch()}>Retry</button></p> : query.data?.data.length ? <div className="mt-4 space-y-3">{query.data.data.map((row) => <article className="rounded-lg border p-3 text-sm" key={row.id}><div className="flex flex-wrap justify-between gap-2"><strong>{title(row.provider_key)}</strong><span>{title(row.status)} · {dateTime(row.retrieved_at)}</span></div>{row.error_code && <p className="mt-1 text-red-700">{title(row.error_code)}</p>}
      {row.result?.line_type && <p className="mt-2">Line type: <strong>{title(row.result.line_type)}</strong>. {row.result.mobile ? "Classified as mobile; ownership still needs confirmation." : "Not classified as mobile."}</p>}
      {!!row.result?.technologies?.length && <div className="mt-2"><p>Observed technologies:</p><p className="mt-1 text-[#5f7273]">{row.result.technologies.slice(0, 12).map((tech) => tech.name).join(", ")}</p></div>}
      {!!row.result?.emails?.length && <div className="mt-2"><p>Found business emails:</p><p className="mt-1 text-[#5f7273]">{row.result.emails.map((email) => email.email).join(", ")}</p></div>}
      {row.result?.observation && <p className="mt-2 text-[#5f7273]">{row.result.observation}</p>}
      {row.source_url && <a className="link mt-2 inline-block" href={row.source_url} target="_blank" rel="noreferrer">Provider source</a>}
    </article>)}</div> : <p className="none">No provider checks yet.</p>}
  </section>;
}
