"use client";

import { useState } from "react";
import Link from "next/link";
import { useMutation, useQuery } from "@tanstack/react-query";
import { apiRequest } from "@/lib/api";
import { useAuth } from "@/lib/auth-context";
import { FormError, State, dateTime, title, useRefresh } from "./shared";

type Opportunity = { id: string; business_id: string; business_name: string; area: string | null; service: string; status: string; score: number | null; confidence: string | null; owner_id: string | null; owner_name: string | null };
type Detail = Opportunity & { findings: { id: string; title: string; audit_id: string; review_state: string }[] };
type Activity = { id: string; summary: string; created_at: string };
type Page<T> = { data: T[]; meta: { total: number } };
const stages = ["new", "qualified", "contacted", "interested", "negotiation", "converted", "lost"];

export function CrmInspector({ opportunity }: { opportunity: Opportunity | null }) {
  const auth = useAuth(); const refresh = useRefresh(); const [note, setNote] = useState("");
  const id = opportunity?.id ?? "";
  const detail = useQuery({ queryKey: ["crm-inspector", id], enabled: !!id, queryFn: ({ signal }) => apiRequest<{ data: Detail }>(`/opportunities/${id}`, { signal }).then((r) => r.data) });
  const activity = useQuery({ queryKey: ["crm-inspector-activity", id], enabled: !!id, queryFn: ({ signal }) => apiRequest<Page<Activity>>(`/activities?opportunity_id=${id}&per_page=4`, { signal }) });
  const stage = useMutation({ mutationFn: (status: string) => apiRequest(`/opportunities/${id}`, { method: "PATCH", body: JSON.stringify({ status }) }), onSuccess: () => refresh(["crm", "dashboard", "opportunities-exact", "crm-inspector", "crm-inspector-activity"]) });
  const owner = useMutation({ mutationFn: (owner_id: string) => apiRequest(`/opportunities/${id}`, { method: "PATCH", body: JSON.stringify({ owner_id }) }), onSuccess: () => refresh(["crm", "crm-inspector", "crm-inspector-activity"]) });
  const saveNote = useMutation({ mutationFn: () => apiRequest("/activities", { method: "POST", body: JSON.stringify({ business_id: opportunity?.business_id, opportunity_id: id, kind: "note", summary: note }) }), onSuccess: async () => { setNote(""); await refresh(["crm-inspector-activity", "activities"]); } });
  if (!opportunity) return <div className="empty"><p>No opportunities yet. Add one from a business record.</p></div>;
  const shown = detail.data ?? opportunity;
  const finding = detail.data?.findings?.find((f) => f.review_state !== "rejected");
  return <><div><h2 className="tt">{shown.business_name}</h2><p className="ss">{title(shown.service)} · {shown.area || "Area unknown"}</p><div className="tags"><span className="tag">{title(shown.status)}</span><span className="tag o">{shown.confidence ? `${title(shown.confidence)} confidence` : "Evidence pending"}</span></div></div><div className="sc2"><strong className="big">{shown.score ?? "—"}</strong><span className="tr"><i style={{ width: `${shown.score ?? 0}%`, background: "#23696c" }} /></span><span className="text-xs text-[#5f7273]">Opportunity score</span></div><div><label className="l" htmlFor="crm-stage">Stage</label><select className="ctl" id="crm-stage" value={shown.status} disabled={stage.isPending} onChange={(e) => stage.mutate(e.target.value)}>{stages.map((s) => <option value={s} key={s}>{title(s)}</option>)}</select><FormError error={stage.error} /></div><div><label className="l" htmlFor="crm-owner">Assigned to</label><select className="ctl" id="crm-owner" value={shown.owner_id ?? ""} disabled={owner.isPending} onChange={(e) => owner.mutate(e.target.value)}><option value="">Unassigned</option>{shown.owner_id && <option value={shown.owner_id}>{shown.owner_name || `User ${shown.owner_id}`}</option>}{auth.user && auth.user.id !== shown.owner_id && <option value={auth.user.id}>{auth.user.name}</option>}</select><FormError error={owner.error} /></div><div className="ev"><span className="k">Evidence to check</span>{finding ? <><b>{finding.title}</b><span>Stored audit finding</span><Link href={`/reports/${finding.audit_id}`}>Open report →</Link></> : <><b>No linked findings yet</b><Link href={`/opportunities/${id}`}>Open full opportunity →</Link></>}</div><form onSubmit={(e) => { e.preventDefault(); saveNote.mutate(); }}><label className="l" htmlFor="crm-note">Add a note</label><textarea className="ctl" id="crm-note" value={note} onChange={(e) => setNote(e.target.value)} required minLength={2} placeholder="Record what the team should know" /><button className="btn sm mt-2" disabled={saveNote.isPending || note.trim().length < 2}>Save note</button><FormError error={saveNote.error} /></form><div><h3 className="l">Recent activity</h3>{activity.isPending ? <State loading error={null} /> : activity.data?.data.length ? <ul className="act">{activity.data.data.map((a) => <li key={a.id}>{a.summary}<time>{dateTime(a.created_at)}</time></li>)}</ul> : <p className="ss">No activity yet.</p>}</div><Link className="link" href={`/businesses/${shown.business_id}`}>Business profile →</Link></>;
}
