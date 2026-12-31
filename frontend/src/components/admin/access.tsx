"use client";

import Link from "next/link";
import Image from "next/image";
import { usePathname, useRouter } from "next/navigation";
import { useCallback, useEffect, useMemo, useRef, useState, type FormEvent, type ReactNode } from "react";
import { getMessages, type Locale } from "@/lib/i18n";
import { resolveProductImage } from "@/lib/catalog";
import { ApiRequestError, useSession } from "@/lib/session";
import { Permission, Role, TeamMember, Copy, ManagerProps, LoadMoreButton, AdminTable, AdminSectionHeader, Toggle, AdminFormTitle, FormActions } from "./shared";
import { OrderAlertSettingsManager } from "./order-alerts";

export function RoleManager({ roles, permissions, canManage, busy, m, submit, ...listProps }: ManagerProps & { roles: Role[]; permissions: Permission[]; canManage: boolean }) {
  const [id, setId] = useState(""); const [name, setName] = useState(""); const [active, setActive] = useState(true); const [permissionIds, setPermissionIds] = useState<string[]>([]);
  function choose(value: string) { setId(value); const row = roles.find((item) => item.id === value); setName(row?.name ?? ""); setActive(row?.active ?? true); setPermissionIds(row?.permissions.map((permission) => permission.id) ?? []); }
  function save(event: FormEvent) { event.preventDefault(); const normalizedName = name.normalize("NFKD").replace(/[\u0300-\u036f]/g, "").toLowerCase().replace(/[^a-z0-9]+/g, "-").replace(/^-+|-+$/g, "").slice(0, 60) || "role"; const data = id ? { name, active, permissionIds } : { code: `custom-${normalizedName}-${crypto.randomUUID().slice(0, 8)}`, name, permissionIds }; void submit(id ? `/api/v1/admin/roles/${encodeURIComponent(id)}` : "/api/v1/admin/roles", id ? "PUT" : "POST", data, m.adminSaved, () => choose("")); }
  return <section className="admin-section"><AdminSectionHeader title={m.adminRoles} note={m.roleAdminNote} m={m} canCreate={canManage} formResource="roles" /><AdminTable formResource="roles" headers={[m.roleName, m.adminStatus, ...(canManage ? [m.edit] : [])]} emptyLabel={m.noAdminRecords} rows={roles.map((row) => ({ id: row.id, label: row.name, cells: [row.active ? m.active : m.inactive, ...(canManage ? [m.edit] : [])], selected: canManage && id === row.id, onSelect: canManage ? () => choose(row.id) : undefined }))} /><LoadMoreButton resource="roles" props={{ ...listProps, m }} />
    {canManage && <form className="admin-form admin-form-complex" onSubmit={save}><AdminFormTitle title={id ? m.editRole : m.createRole} m={m} /><label className="field-label"><span>{m.roleName}</span><input required maxLength={120} value={name} onChange={(e) => setName(e.target.value)} /></label>{id && <Toggle label={m.active} checked={active} set={setActive} />}
      <fieldset className="permission-picker"><legend>{m.choosePermissions}</legend>{permissions.filter((permission) => permission.active).map((permission) => <label className="checkbox-field" key={permission.id}><input type="checkbox" checked={permissionIds.includes(permission.id)} onChange={(e) => setPermissionIds(e.target.checked ? [...permissionIds, permission.id] : permissionIds.filter((value) => value !== permission.id))} /><span>{permission.label}</span></label>)}{permissions.length === 0 && <p>{m.noPermissions}</p>}</fieldset>
      <FormActions busy={busy} m={m} reset={() => choose("")} editing={Boolean(id)} /></form>}
  </section>;
}

export function PermissionManager({ permissions, canManage, busy, m, submit, ...listProps }: ManagerProps & { permissions: Permission[]; canManage: boolean }) {
  const [id, setId] = useState(""); const permission = permissions.find((row) => row.id === id); const [module, setModule] = useState(""); const [action, setAction] = useState(""); const [label, setLabel] = useState(""); const [active, setActive] = useState(true);
  function choose(value: string) { setId(value); const row = permissions.find((item) => item.id === value); setModule(row?.module ?? ""); setAction(row?.action ?? ""); setLabel(row?.label ?? ""); setActive(row?.active ?? true); }
  function save(event: FormEvent) { event.preventDefault(); const data = id ? { label, active } : { module, action, label }; void submit(id ? `/api/v1/admin/permissions/${encodeURIComponent(id)}` : "/api/v1/admin/permissions", id ? "PUT" : "POST", data, m.adminSaved, () => choose("")); }
  return <section className="admin-section"><AdminSectionHeader title={m.adminPermissions} note={m.permissionAdminNote} m={m} canCreate={canManage} formResource="permissions" /><AdminTable formResource="permissions" headers={[m.label, m.adminPermissions, m.adminStatus, ...(canManage ? [m.edit] : [])]} emptyLabel={m.noAdminRecords} rows={permissions.map((row) => ({ id: row.id, label: row.label, cells: [row.code, row.active ? m.active : m.inactive, ...(canManage ? [m.edit] : [])], selected: canManage && id === row.id, onSelect: canManage ? () => choose(row.id) : undefined }))} /><LoadMoreButton resource="permissions" props={{ ...listProps, m }} />
    {canManage && <form className="admin-form admin-form-complex" onSubmit={save}><AdminFormTitle title={id ? m.editPermission : m.createPermission} m={m} />{!id && <div className="form-grid"><label className="field-label"><span>{m.module}</span><input required maxLength={80} pattern="[a-z][a-z0-9_-]*" value={module} onChange={(e) => setModule(e.target.value)} /></label><label className="field-label"><span>{m.action}</span><input required maxLength={80} pattern="[a-z][a-z0-9_-]*" value={action} onChange={(e) => setAction(e.target.value)} /></label></div>}<label className="field-label"><span>{m.label}</span><input required maxLength={160} value={label} onChange={(e) => setLabel(e.target.value)} /></label>{id && <Toggle label={m.active} checked={active} set={setActive} />}<FormActions busy={busy} m={m} reset={() => choose("")} editing={Boolean(id)} /></form>}
  </section>;
}

export function TeamMembersManager({ members, canManage, m, listProps }: { members: TeamMember[]; canManage: boolean; m: Copy; listProps: Pick<ManagerProps, "hasMore" | "loadingMore" | "loadMore"> }) {
  return <section className="admin-section admin-team-members">
    <AdminSectionHeader title={m.teamMembers} note={m.teamAdminNote} m={m} canCreate={canManage} createLabel={m.addTeamMember} formResource="users" />
    <AdminTable formResource="users" headers={[m.email, m.teamRoles, m.adminStatus, ...(canManage ? [m.edit] : [])]} emptyLabel={m.noTeamMembers} rows={members.map((member) => ({ id: member.id, label: member.email, cells: [member.roles.map((role) => role.name).join(", ") || "—", member.active ? m.active : m.inactive, ...(canManage ? [m.edit] : [])], selected: false, onSelect: canManage ? () => undefined : undefined }))} />
    <LoadMoreButton resource="team" props={{ ...listProps, m }} />
  </section>;
}

export function UserRoleManager({ roles, initialMember, memberId, busy, m, submit }: ManagerProps & { roles: Role[]; initialMember: TeamMember | null; memberId: string | null }) {
  const { request } = useSession();
  const [email, setEmail] = useState(initialMember?.email ?? ""); const [accountId, setAccountId] = useState(initialMember?.id ?? ""); const [roleIds, setRoleIds] = useState<string[]>(initialMember?.roles.filter((role) => role.active).map((role) => role.id) ?? []);
  const [lookupBusy, setLookupBusy] = useState(false); const [lookupError, setLookupError] = useState(""); const [accountLoaded, setAccountLoaded] = useState(false);
  useEffect(() => {
    let current = true;
    const applyMember = (member: TeamMember) => { if (!current) return; setEmail(member.email); setAccountId(member.id); setRoleIds(member.roles.filter((role) => role.active).map((role) => role.id)); setAccountLoaded(true); setLookupError(""); };
    if (initialMember) applyMember(initialMember);
    else if (memberId) void request<TeamMember>(`/api/v1/admin/users/${encodeURIComponent(memberId)}`, {}, { requiresAuth: true }).then(applyMember).catch((reason) => { if (current) setLookupError(reason instanceof Error ? reason.message : m.requestFailed); });
    return () => { current = false; };
  }, [initialMember, memberId, m.requestFailed, request]);
  async function lookupAccount() {
    setLookupBusy(true); setLookupError(""); setAccountLoaded(false); setAccountId(""); setRoleIds([]);
    try {
      const account = await request<{ id: string; email: string; roles: string[] }>(`/api/v1/admin/users/lookup?email=${encodeURIComponent(email.trim())}`, {}, { requiresAuth: true });
      setAccountId(account.id); setRoleIds(account.roles.filter((roleId) => roles.some((role) => role.id === roleId && role.active))); setAccountLoaded(true);
    } catch (reason) { setLookupError(reason instanceof Error ? reason.message : m.accountLookupFailed); }
    finally { setLookupBusy(false); }
  }
  function save(event: FormEvent) { event.preventDefault(); if (!accountId) return; void submit(`/api/v1/admin/users/${encodeURIComponent(accountId)}/roles`, "PUT", { roleIds }, m.adminSaved); }
  const activeRoles = roles.filter((role) => role.active);
  return <section className="admin-section admin-role-assignment">
    <header className="admin-section-heading"><div><h2>{memberId ? m.editTeamAccess : m.addTeamMember}</h2><p>{initialMember?.email ?? (memberId ? m.loading : m.teamAccountRequired)}</p></div></header>
    <form className="admin-form admin-form-complex admin-role-assignment-form" onSubmit={save}>
      {!memberId && <div className="admin-role-step"><span className="admin-role-step-number" aria-hidden="true">1</span><div className="admin-role-account-lookup"><label className="field-label"><span>{m.email}</span><input required type="email" maxLength={190} autoComplete="email" value={email} onChange={(e) => { setEmail(e.target.value); setAccountId(""); setAccountLoaded(false); setRoleIds([]); setLookupError(""); }} /></label><button className="button button-secondary" type="button" disabled={lookupBusy || !email.trim()} onClick={() => void lookupAccount()}>{lookupBusy ? m.loading : m.lookupAccount}</button>{lookupError && <p role="alert" className="form-status">{lookupError}</p>}{accountLoaded && <p role="status" className="form-success">{m.accountFound}</p>}</div></div>}
      <fieldset className="permission-picker admin-assignment-roles"><legend><span className="admin-role-step-number" aria-hidden="true">2</span>{m.assignRoles}</legend><p className="admin-role-picker-hint">{m.assignmentRoleHint}</p>
        {activeRoles.length ? <div className="admin-role-options">{activeRoles.map((role) => <label className="checkbox-field admin-role-option" key={role.id}><input type="checkbox" checked={roleIds.includes(role.id)} onChange={(e) => setRoleIds(e.target.checked ? [...roleIds, role.id] : roleIds.filter((value) => value !== role.id))} /><span><strong>{role.name}</strong></span></label>)}</div> : <p className="admin-role-empty">{m.noActiveRoles}</p>}
      </fieldset>
      <aside className="admin-role-warning" aria-label={m.rolesReplaceTitle}><strong>{m.rolesReplaceTitle}</strong><p>{m.rolesReplaceNote}</p></aside>
      <div className="inline-actions"><button className="button button-primary" type="submit" disabled={busy || !accountId || activeRoles.length === 0}>{busy ? m.loading : m.saveAssignment}</button></div>
    </form>
  </section>;
}

export type AccessView = "members" | "roles" | "permissions" | "alerts";

export function UserAccessManager({ locale, initialView, formRecord, teamMembers, roles, permissions, canAssignRoles, canReadRoles, canManageRoles, canReadPermissions, canManagePermissions, canReadAlerts, canManageAlerts, busy, m, submit, ...listProps }: ManagerProps & { canReadAlerts: boolean; canManageAlerts: boolean; initialView: AccessView; formRecord: string | null; teamMembers: TeamMember[]; roles: Role[]; permissions: Permission[]; canAssignRoles: boolean; canReadRoles: boolean; canManageRoles: boolean; canReadPermissions: boolean; canManagePermissions: boolean }) {
  const [selectedView, setSelectedView] = useState<AccessView>(initialView === "permissions" ? "roles" : initialView);
  useEffect(() => setSelectedView(initialView === "permissions" ? "roles" : initialView), [initialView]);
  const isAssignmentForm = formRecord !== null && (initialView === "members");
  const selectedMember = formRecord && formRecord !== "new" ? teamMembers.find((member) => member.id === formRecord) ?? null : null;
  const isPermissionsForm = formRecord !== null && initialView === "permissions";
  const views: { id: AccessView; label: string; visible: boolean }[] = [
    { id: "members", label: m.teamMembers, visible: canAssignRoles && canReadRoles },
    { id: "roles", label: m.accessRoles, visible: canReadRoles },
    { id: "alerts", label: m.orderAlerts, visible: canReadAlerts && formRecord === null },
  ];
  const visibleViews = views.filter((view) => view.visible);
  const view = visibleViews.some((item) => item.id === selectedView) ? selectedView : visibleViews[0]?.id;
  const canViewAdvanced = canReadPermissions;
  return <div className="admin-access-workspace">{visibleViews.length > 1 && <nav className="admin-tabs" aria-label={m.adminSettings}>{visibleViews.map((item) => <button key={item.id} type="button" aria-current={view === item.id ? "page" : undefined} onClick={() => setSelectedView(item.id)}>{item.label}</button>)}</nav>}
    {view === "members" && canAssignRoles && canReadRoles && <>
      {!isAssignmentForm && <TeamMembersManager members={teamMembers} canManage={canAssignRoles} m={m} listProps={{ hasMore: listProps.hasMore, loadingMore: listProps.loadingMore, loadMore: listProps.loadMore }} />}
      {isAssignmentForm && <UserRoleManager locale={locale} roles={roles} initialMember={selectedMember} memberId={formRecord && formRecord !== "new" ? formRecord : null} busy={busy} m={m} submit={submit} hasMore={listProps.hasMore} loadingMore={listProps.loadingMore} loadMore={listProps.loadMore} />}
    </>}
    {view === "roles" && canReadRoles && <>
      {!isPermissionsForm && <RoleManager locale={locale} roles={roles} permissions={permissions} canManage={canManageRoles && canReadPermissions} busy={busy} m={m} submit={submit} hasMore={listProps.hasMore} loadingMore={listProps.loadingMore} loadMore={listProps.loadMore} />}
    </>}
    {view === "alerts" && <OrderAlertSettingsManager canManage={canManageAlerts} m={m} />}
    {canViewAdvanced && view !== "alerts" && <details className="admin-access-advanced" open={isPermissionsForm}><summary>{m.advancedPermissions}</summary><PermissionManager locale={locale} permissions={permissions} canManage={canManagePermissions} busy={busy} m={m} submit={submit} hasMore={listProps.hasMore} loadingMore={listProps.loadingMore} loadMore={listProps.loadMore} /></details>}
  </div>;
}
