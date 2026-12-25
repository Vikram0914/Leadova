import { apiRequest } from "@/lib/api";
import type { Role } from "@/types/domain";

export type StaffRecord = { id: string; name: string; email: string; mobile: string | null; role: Role; status: "active" | "inactive"; joined_at: string; last_login_at: string | null };
export type ActivityRecord = { id: string; kind: string; summary: string; business_id: string; opportunity_id: string | null; created_at: string };
export type StaffAssignments = { businesses: { id: string; name: string; industry: string; area: string }[]; opportunities: { id: string; business_name: string; service: string; status: string; score: number }[]; follow_ups: { id: string; title: string; due_at: string; completed_at: string | null }[] };
export type PageMeta = { page: number; per_page: number; total: number; last_page: number };
export type Page<T> = { data: T[]; meta: PageMeta };
export type WorkspaceSettings = { id: string; name: string; timezone: string; daily_digest: boolean; overdue_alerts: boolean; require_outreach_approval: boolean; session_minutes: number; retention_days: number; monthly_budget: string };
export type NotificationPreferences = { due_follow_ups: boolean; run_results: boolean; assignments: boolean };
type StaffInput = { name: string; email: string; mobile: string; role: Role; status: StaffRecord["status"]; password?: string; password_confirmation?: string };

export const teamApi = {
  list: (params: URLSearchParams, signal?: AbortSignal) => apiRequest<Page<StaffRecord>>(`/users?${params}`, { signal }),
  get: (id: string, signal?: AbortSignal) => apiRequest<{ data: StaffRecord }>(`/users/${encodeURIComponent(id)}`, { signal }),
  create: (input: StaffInput) => apiRequest<{ data: StaffRecord }>("/users", { method: "POST", body: JSON.stringify(input) }),
  update: (id: string, input: StaffInput) => apiRequest<{ data: StaffRecord }>(`/users/${encodeURIComponent(id)}`, { method: "PATCH", body: JSON.stringify(input) }),
  status: (id: string, status: StaffRecord["status"]) => apiRequest<{ data: StaffRecord }>(`/users/${encodeURIComponent(id)}/status`, { method: "PATCH", body: JSON.stringify({ status }) }),
  activity: (id: string, page = 1, signal?: AbortSignal) => apiRequest<Page<ActivityRecord>>(`/users/${encodeURIComponent(id)}/activity?page=${page}&per_page=20`, { signal }),
  assignments: (id: string, signal?: AbortSignal) => apiRequest<{ data: StaffAssignments }>(`/users/${encodeURIComponent(id)}/assignments`, { signal }),
  workspace: (signal?: AbortSignal) => apiRequest<{ data: WorkspaceSettings }>("/workspace", { signal }),
  updateWorkspace: (patch: Partial<Omit<WorkspaceSettings, "id">>) => apiRequest<{ data: WorkspaceSettings }>("/workspace", { method: "PATCH", body: JSON.stringify(patch) }),
  preferences: (signal?: AbortSignal) => apiRequest<{ data: NotificationPreferences }>("/notification-preferences", { signal }),
  updatePreferences: (patch: Partial<NotificationPreferences>) => apiRequest<{ data: NotificationPreferences }>("/notification-preferences", { method: "PATCH", body: JSON.stringify(patch) }),
};
