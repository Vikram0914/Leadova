"use client";

import { useState } from "react";
import { useQuery, useQueryClient } from "@tanstack/react-query";
import Link from "next/link";
import { ChevronLeft, ChevronRight, Eye, Pencil, Plus, Search } from "lucide-react";
import { toast } from "sonner";
import { Button } from "@/components/ui/button";
import { Dialog, DialogContent, DialogTitle } from "@/components/ui/dialog";
import { Input } from "@/components/ui/input";
import { ApiError } from "@/lib/api";
import { teamApi, type StaffRecord } from "@/lib/team-api";
import type { Role } from "@/types/domain";

const selectClass = "h-9 rounded-lg border border-[#d7e5e2] bg-white px-3 text-sm outline-none focus-visible:ring-2 focus-visible:ring-[#167d8d]";

export function TeamManagementPage() {
  const queryClient = useQueryClient();
  const [query, setQuery] = useState("");
  const [role, setRole] = useState("");
  const [status, setStatus] = useState("");
  const [sort, setSort] = useState("name");
  const [direction, setDirection] = useState("asc");
  const [page, setPage] = useState(1);
  const [perPage, setPerPage] = useState(10);
  const [showAdd, setShowAdd] = useState(false);
  const [saving, setSaving] = useState(false);
  const [form, setForm] = useState({ name: "", email: "", mobile: "", password: "", password_confirmation: "", role: "staff" as Role, status: "active" as StaffRecord["status"] });

  const params = new URLSearchParams({ page: String(page), per_page: String(perPage), sort, direction });
  if (query) params.set("search", query);
  if (role) params.set("role", role);
  if (status) params.set("status", status);
  const staffQuery = useQuery({ queryKey: ["staff", params.toString()], queryFn: ({ signal }) => teamApi.list(params, signal) });
  const result = staffQuery.data ?? null; const loading = staffQuery.isPending; const error = staffQuery.error?.message ?? "";
  const load = async () => { await queryClient.invalidateQueries({ queryKey: ["staff"] }); };

  async function create(event: React.FormEvent) {
    event.preventDefault();
    if (form.password !== form.password_confirmation) { toast.error("Passwords do not match."); return; }
    setSaving(true);
    try {
      await teamApi.create(form);
      setShowAdd(false); setForm({ name: "", email: "", mobile: "", password: "", password_confirmation: "", role: "staff", status: "active" });
      setPage(1); await load(); toast.success("Staff member added.");
    } catch (cause) { toast.error(cause instanceof ApiError ? cause.message : "Could not add staff."); }
    finally { setSaving(false); }
  }

  async function toggle(member: StaffRecord) {
    try { await teamApi.status(member.id, member.status === "active" ? "inactive" : "active"); await load(); toast.success("Staff status updated."); }
    catch (cause) { toast.error(cause instanceof Error ? cause.message : "Could not update staff."); }
  }

  function changeSort(key: string) { if (sort === key) setDirection(direction === "asc" ? "desc" : "asc"); else { setSort(key); setDirection("asc"); } setPage(1); }
  const staff = result?.data ?? [];
  const meta = result?.meta;

  return <div className="space-y-6 pb-8">
    <header className="flex flex-wrap items-end justify-between gap-4"><div><p className="text-xs font-semibold uppercase tracking-[0.16em] text-[#2d8387]">Administration / People</p><h1 className="mt-2 text-3xl font-semibold tracking-tight text-[#123c43]">Team management</h1><p className="mt-2 text-sm text-muted-foreground">Manage real staff accounts and access.</p></div><Button onClick={() => setShowAdd(true)}><Plus size={16} /> Add staff</Button></header>
    <section className="overflow-hidden rounded-xl border border-[#dce8e5] bg-white shadow-sm">
      <div className="flex flex-wrap gap-3 border-b p-4"><label className="relative min-w-52 flex-1"><Search size={16} className="absolute left-3 top-2.5 text-[#6b8588]" /><Input type="search" className="pl-9" value={query} onChange={(event) => { setQuery(event.target.value); setPage(1); }} placeholder="Search staff" aria-label="Search staff" /></label><select className={selectClass} value={role} onChange={(event) => { setRole(event.target.value); setPage(1); }} aria-label="Filter role"><option value="">All roles</option><option value="admin">Admin</option><option value="staff">Staff</option></select><select className={selectClass} value={status} onChange={(event) => { setStatus(event.target.value); setPage(1); }} aria-label="Filter status"><option value="">All statuses</option><option value="active">Active</option><option value="inactive">Inactive</option></select></div>
      {error && <div className="p-5 text-sm text-red-700" role="alert">{error} <Button variant="outline" size="sm" onClick={() => void load()}>Retry</Button></div>}
      <div className="overflow-x-auto"><table className="w-full min-w-[800px] text-left text-sm"><thead className="bg-[#f5f9f7] text-xs text-[#566e70]"><tr>{[["name", "Staff"], ["role", "Role"], ["status", "Status"], ["joined_at", "Joined"]].map(([key, label]) => <th key={key} className="border-b px-4 py-3"><button type="button" onClick={() => changeSort(key)} className="font-semibold hover:text-[#123c43]">{label}{sort === key ? direction === "asc" ? " ↑" : " ↓" : ""}</button></th>)}<th className="border-b px-4 py-3">Mobile</th><th className="border-b px-4 py-3 text-right">Actions</th></tr></thead><tbody className="divide-y">{staff.map((member) => <tr key={member.id} className="hover:bg-[#f7fbf9]"><td className="px-4 py-3"><span className="block font-semibold text-[#123c43]">{member.name}</span><span className="text-xs text-muted-foreground">{member.email}</span></td><td className="px-4 py-3 capitalize">{member.role}</td><td className="px-4 py-3 capitalize">{member.status}</td><td className="px-4 py-3">{member.joined_at}</td><td className="px-4 py-3">{member.mobile || "—"}</td><td className="px-4 py-3"><div className="flex justify-end gap-2"><Button size="sm" variant="outline" render={<Link href={`/team/${member.id}`} aria-label={`View ${member.name}`} />}><Eye size={15} /> View</Button><Button size="sm" variant="outline" render={<Link href={`/team/${member.id}/edit`} aria-label={`Edit ${member.name}`} />}><Pencil size={15} /> Edit</Button><Button size="sm" variant="ghost" onClick={() => void toggle(member)}>{member.status === "active" ? "Deactivate" : "Activate"}</Button></div></td></tr>)}{!staff.length && !loading && !error && <tr><td colSpan={6} className="px-4 py-12 text-center text-muted-foreground">No staff match these filters.</td></tr>}{loading && <tr><td colSpan={6} className="px-4 py-10 text-center text-muted-foreground">Loading staff…</td></tr>}</tbody></table></div>
      {meta && <div className="flex flex-wrap items-center justify-between gap-3 border-t px-4 py-3 text-sm"><span>{meta.total ? `Showing ${(meta.page - 1) * meta.per_page + 1}–${Math.min(meta.page * meta.per_page, meta.total)} of ${meta.total}` : "0 staff"}</span><div className="flex items-center gap-2"><label>Rows <select value={perPage} onChange={(event) => { setPerPage(Number(event.target.value)); setPage(1); }} className={selectClass}><option value={10}>10</option><option value={20}>20</option><option value={50}>50</option></select></label><Button size="sm" variant="outline" disabled={page <= 1} onClick={() => setPage(page - 1)}><ChevronLeft size={15} /> Previous</Button><span>{page} / {Math.max(1, meta.last_page)}</span><Button size="sm" variant="outline" disabled={page >= meta.last_page} onClick={() => setPage(page + 1)}>Next <ChevronRight size={15} /></Button></div></div>}
    </section>
    <Dialog open={showAdd} onOpenChange={setShowAdd}><DialogContent className="max-h-[90vh] max-w-lg overflow-y-auto p-6"><DialogTitle>Add staff member</DialogTitle><form onSubmit={create} className="mt-4 space-y-4">{([['name','Full name'],['email','Work email'],['mobile','Mobile number'],['password','Password'],['password_confirmation','Confirm password']] as const).map(([key,label]) => <label key={key} className="block text-sm font-medium">{label}<Input className="mt-1" type={key.includes('password') ? 'password' : key === 'email' ? 'email' : 'text'} value={form[key]} onChange={(event) => setForm({ ...form, [key]: event.target.value })} required minLength={key.includes('password') ? 12 : undefined} /></label>)}<div className="grid grid-cols-2 gap-3"><label className="text-sm">Role<select className={`${selectClass} mt-1 w-full`} value={form.role} onChange={(event) => setForm({ ...form, role: event.target.value as Role })}><option value="staff">Staff</option><option value="admin">Admin</option></select></label><label className="text-sm">Status<select className={`${selectClass} mt-1 w-full`} value={form.status} onChange={(event) => setForm({ ...form, status: event.target.value as StaffRecord["status"] })}><option value="active">Active</option><option value="inactive">Inactive</option></select></label></div><div className="flex justify-end gap-2"><Button type="button" variant="outline" onClick={() => setShowAdd(false)}>Cancel</Button><Button type="submit" disabled={saving}>{saving ? "Adding…" : "Add staff"}</Button></div></form></DialogContent></Dialog>
  </div>;
}


