"use client";

import Link from "next/link";
import { usePathname, useRouter } from "next/navigation";
import { useCallback, useEffect, useState, type FormEvent } from "react";
import { getAccessMessages, type AccessAreaKey, type AccessLevel, type AccessMessages } from "@/lib/access-messages";
import type { Locale } from "@/lib/i18n";
import { ApiRequestError, useSession } from "@/lib/session";
import { getActivityMessages } from "@/lib/activity-messages";
import { ActivityManager } from "./activity";
import { OrderAlertSettingsManager } from "./order-alerts";
import { adminResourceFormPath, adminRootPath, type Copy } from "./shared";

type Access = Record<AccessAreaKey, AccessLevel>;
type Role = { id: string; name: string; active: boolean; memberCount: number; access: Access; partial: AccessAreaKey[]; editable: boolean; version: string };
type RoleName = { id: string; name: string; active: boolean };
type RoleMember = { id: string; email: string; active: boolean; otherRoles: RoleName[] };
type RoleSheet = Role & { members: RoleMember[] };
type TeamMember = { id: string; email: string; active: boolean; roles: RoleName[]; version: string };
type Area = { area: AccessAreaKey; levels: AccessLevel[]; grantable: AccessLevel[] };

const rolesPath = "/api/v1/admin/roles";
const pageSize = 100;

function accessError(reason: unknown, t: AccessMessages): string {
  if (!(reason instanceof ApiRequestError)) return t.failed;
  return t.errors[reason.code ?? ""] ?? (reason.status === 403 ? t.notAllowed : reason.status === 404 ? t.notFound : t.failed);
}

/** Requests of these screens, all signed in. */
function useAccessApi() {
  const { request } = useSession();
  const get = useCallback(<T,>(path: string) => request<T>(path, {}, { requiresAuth: true }), [request]);
  const send = useCallback(<T,>(method: "POST" | "PUT" | "DELETE", path: string, body?: unknown) => request<T>(path, { method, ...(body === undefined ? {} : { body: JSON.stringify(body) }) }, { requiresAuth: true }), [request]);
  const getAll = useCallback(async <T,>(path: string): Promise<T[]> => {
    const rows: T[] = [];
    for (let page = 1; ; page += 1) {
      const items = await get<T[]>(`${path}?page=${page}&size=${pageSize}`);
      rows.push(...items);
      if (items.length < pageSize) return rows;
    }
  }, [get]);
  return { get, getAll, send };
}

function useLoaded<T>(load: () => Promise<T>, t: AccessMessages) {
  const [value, setValue] = useState<T | null>(null);
  const [error, setError] = useState("");
  useEffect(() => {
    let current = true;
    load().then((result) => { if (current) setValue(result); }).catch((reason) => { if (current) setError(accessError(reason, t)); });
    return () => { current = false; };
  }, [load, t]);
  return { value, setValue, error };
}

function Pending({ error, m }: { error: string; m: Copy }) {
  return error ? <p role="alert" className="form-status">{error}</p> : <p role="status" className="admin-loading-inline">{m.loading}</p>;
}

function StatusBadge({ active, t }: { active: boolean; t: AccessMessages }) {
  return <span className={`dash-badge ${active ? "dash-status-delivered" : "dash-status-cancelled"}`}>{active ? t.on : t.off}</span>;
}

/** Managing the newsletter only served campaign drafts, which are not shown any more: offered only to a role that already has it. */
function offeredLevels({ area, levels }: Area, current?: AccessLevel): AccessLevel[] {
  return area === "newsletter" && current !== "manage" ? levels.filter((level) => level !== "manage") : levels;
}

function accessSummary(role: Role, areas: Area[], t: AccessMessages): string {
  if (areas.every((area) => role.access[area.area] === offeredLevels(area, role.access[area.area]).at(-1))) return t.fullAccess;
  const named = (level: AccessLevel) => areas.filter(({ area }) => role.access[area] === level).map(({ area }) => t.areas[area].name).join(", ");
  return ([["manage", t.manages], ["view", t.views]] as const).map(([level, label]) => [label, named(level)]).filter(([, names]) => names).map(([label, names]) => `${label}${t.colon}${names}`).join(" · ") || t.noAccess;
}

function RoleList({ canManage, m, t }: { canManage: boolean; m: Copy; t: AccessMessages }) {
  const pathname = usePathname();
  const { get, getAll } = useAccessApi();
  const load = useCallback(async () => {
    const [roles, areas] = await Promise.all([getAll<Role>(rolesPath), get<{ items: Area[] }>(`${rolesPath}/areas`)]);
    return { roles, areas: areas.items };
  }, [get, getAll]);
  const { value, error } = useLoaded(load, t);
  return <section className="admin-section">
    <header className="admin-section-heading"><div><h2>{t.roles}</h2><p>{t.rolesNote}</p></div>{canManage && <Link className="button button-primary" href={adminResourceFormPath(pathname, "roles", "new")}>{t.newRole}</Link>}</header>
    {!value ? <Pending error={error} m={m} /> : value.roles.length === 0 ? <p>{t.noRoles}</p> : <ul className="access-list">{value.roles.map((role) => <li key={role.id}>
      <Link href={adminResourceFormPath(pathname, "roles", role.id)}>
        <strong>{role.name}</strong><StatusBadge active={role.active} t={t} />
        <span className="access-list-count">{t.memberCount(role.memberCount)}</span>
        <span className="access-list-note">{accessSummary(role, value.areas, t)}</span>
      </Link>
    </li>)}</ul>}
  </section>;
}

type SheetTab = "rights" | "members";

function RoleSheetPage({ id, canManage, canAssign, justCreated, m, t, onChanged, onCreated }: { id: string | null; canManage: boolean; canAssign: boolean; justCreated: boolean; onCreated: (id: string) => void; m: Copy; t: AccessMessages; onChanged: () => void }) {
  const pathname = usePathname();
  const router = useRouter();
  const { get, send } = useAccessApi();
  const load = useCallback(async () => {
    const [areas, role] = await Promise.all([get<{ items: Area[] }>(`${rolesPath}/areas`), id ? get<RoleSheet>(`${rolesPath}/${encodeURIComponent(id)}`) : null]);
    return { areas: areas.items, role };
  }, [get, id]);
  const { value, setValue, error: loadError } = useLoaded(load, t);
  const [draft, setDraft] = useState<{ name: string; active: boolean; access: Partial<Access> }>({ name: "", active: true, access: {} });
  const [tab, setTab] = useState<SheetTab>(justCreated ? "members" : "rights");
  const [email, setEmail] = useState("");
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const [notice, setNotice] = useState(justCreated ? t.created : "");
  const role = value?.role ?? null;

  useEffect(() => { if (role) setDraft({ name: role.name, active: role.active, access: {} }); }, [role]);

  async function run(work: () => Promise<RoleSheet | null>, done: string) {
    setBusy(true); setError(""); setNotice("");
    try {
      const updated = await work();
      if (updated) { setValue((current) => current && { ...current, role: updated }); onChanged(); }
      setNotice(done);
      return true;
    } catch (reason) {
      setError(accessError(reason, t));
      if (reason instanceof ApiRequestError && reason.code === "changed_meanwhile") { try { setValue(await load()); } catch { /* The first message stays on screen. */ } }
      return false;
    } finally { setBusy(false); }
  }

  if (!value) return <Pending error={loadError} m={m} />;
  const editable = canManage && (role?.editable ?? true);
  const levelOf = (area: AccessAreaKey) => draft.access[area] ?? role?.access[area] ?? "none";

  function save(event: FormEvent) {
    event.preventDefault();
    if (role) void run(() => send<RoleSheet>("PUT", `${rolesPath}/${encodeURIComponent(role.id)}`, { ...draft, version: role.version }), t.saved);
    else void run(async () => { const created = await send<RoleSheet>("POST", rolesPath, { name: draft.name, access: draft.access }); onCreated(created.id); router.replace(adminResourceFormPath(pathname, "roles", created.id)); return null; }, "");
  }
  async function addMember(event: FormEvent) {
    event.preventDefault();
    if (role && await run(() => send<RoleSheet>("POST", `${rolesPath}/${encodeURIComponent(role.id)}/members`, { email: email.trim() }), t.added(email.trim()))) setEmail("");
  }
  function removeMember(member: RoleMember) {
    if (role && window.confirm(t.removeConfirm(member.email, member.otherRoles.map((other) => other.name).join(", ")))) void run(() => send<RoleSheet>("DELETE", `${rolesPath}/${encodeURIComponent(role.id)}/members/${encodeURIComponent(member.id)}`), t.removed(member.email));
  }

  return <section className="admin-section access-sheet">
    <header className="admin-form-page-title"><h3>{role?.name ?? t.newRole}</h3>{role && <StatusBadge active={role.active} t={t} />}</header>
    {role && !editable && <p className="access-notice">{role.editable ? t.readOnly : t.stronger}</p>}
    <div className="adm-tabs" role="tablist" aria-label={role?.name ?? t.newRole}>{(["rights", "members"] as const).map((key) => <button key={key} id={`role-tab-${key}`} type="button" role="tab" aria-selected={tab === key} aria-controls={`role-panel-${key}`} className={tab === key ? "on" : ""} onClick={() => { setTab(key); setError(""); setNotice(""); }}>{key === "rights" ? t.rights : `${t.members}${role ? ` (${role.members.length})` : ""}`}</button>)}</div>
    {error && <p role="alert" className="form-status">{error}</p>}{notice && <p role="status" className="form-success">{notice}</p>}
    <form id="role-panel-rights" role="tabpanel" aria-labelledby="role-tab-rights" hidden={tab !== "rights"} className="admin-card access-form" onSubmit={save}>
      <label className="field-label"><span>{t.roleName}</span><input required maxLength={120} disabled={!editable || busy} value={draft.name} onChange={(event) => setDraft({ ...draft, name: event.target.value })} />{!role && <small>{t.roleNameHint}</small>}</label>
      {role && <div className="access-active"><label className="checkbox-field"><input type="checkbox" aria-describedby="role-active-hint" disabled={!editable || busy} checked={draft.active} onChange={(event) => setDraft({ ...draft, active: event.target.checked })} /><span>{t.roleActive}</span></label><small id="role-active-hint">{t.roleActiveHint}</small></div>}
      <ul className="access-areas">{value.areas.map(({ area, levels, grantable }) => {
        const level = levelOf(area);
        return <li key={area}>
          <label htmlFor={`access-${area}`}>{t.areas[area].name}</label>
          <select id={`access-${area}`} aria-describedby={`access-${area}-note`} disabled={!editable || busy} value={level} onChange={(event) => setDraft({ ...draft, access: { ...draft.access, [area]: event.target.value as AccessLevel } })}>
            {offeredLevels({ area, levels, grantable }, role?.access[area]).map((option) => { const blocked = editable && !grantable.includes(option); return <option key={option} value={option} disabled={blocked}>{t.levels[option]}{blocked ? ` (${t.notGrantable})` : ""}</option>; })}
          </select>
          <p id={`access-${area}-note`}>{level === "none" ? t.areaNone : t.areas[area][level]}{role?.partial.includes(area) && level === role.access[area] ? ` ${t.partial}` : ""}</p>
        </li>;
      })}</ul>
      {editable && <div className="inline-actions"><button className="button button-primary" disabled={busy}>{busy ? m.loading : role ? t.save : t.create}</button><Link className="text-button" href={adminRootPath(pathname)}>{m.cancel}</Link></div>}
    </form>
    <div id="role-panel-members" role="tabpanel" aria-labelledby="role-tab-members" hidden={tab !== "members"} className="admin-card access-form">
      {!role ? <p>{t.membersAfterCreate}</p> : <>
        {role.members.length === 0 ? <p>{t.noMembers}</p> : <ul className="access-members">{role.members.map((member) => <li key={member.id}>
          <span><strong>{member.email}</strong>{!member.active && <small>{t.accountOff}</small>}<small>{member.otherRoles.length ? `${t.otherRoles}${t.colon}${member.otherRoles.map((other) => other.name).join(", ")}` : t.noOtherRole}</small></span>
          {canAssign && role.editable && <button type="button" className="text-button" aria-label={`${t.removeFromRole} ${member.email}`} disabled={busy} onClick={() => removeMember(member)}>{t.removeFromRole}</button>}
        </li>)}</ul>}
        {canAssign && role.editable && <form className="access-add" onSubmit={(event) => void addMember(event)}><h3>{t.addMemberTitle}</h3><p>{role.active ? t.addMemberHint : t.errors.inactive_role}</p>
          {role.active && <div className="access-add-line"><label className="field-label"><span>{t.email}</span><input required type="email" maxLength={190} autoComplete="off" disabled={busy} value={email} onChange={(event) => setEmail(event.target.value)} /></label><button className="button button-primary" disabled={busy}>{t.addToRole}</button></div>}
        </form>}
      </>}
    </div>
  </section>;
}

function TeamList({ m, t }: { m: Copy; t: AccessMessages }) {
  const pathname = usePathname();
  const { getAll } = useAccessApi();
  const load = useCallback(() => getAll<TeamMember>("/api/v1/admin/users"), [getAll]);
  const { value, error } = useLoaded(load, t);
  return <section className="admin-section">
    <header className="admin-section-heading"><div><h2>{t.team}</h2><p>{t.teamNote}</p></div><Link className="button button-primary" href={adminResourceFormPath(pathname, "users", "new")}>{t.addPerson}</Link></header>
    {!value ? <Pending error={error} m={m} /> : value.length === 0 ? <p>{t.noTeam}</p> : <ul className="access-list">{value.map((member) => <li key={member.id}><Link href={adminResourceFormPath(pathname, "users", member.id)}>
      <strong>{member.email}</strong>{member.active ? <span /> : <span className="dash-badge dash-status-cancelled">{t.accountOff}</span>}
      <span className="access-list-note">{member.roles.map((role) => role.active ? role.name : `${role.name} (${t.off.toLowerCase()})`).join(", ")}</span>
    </Link></li>)}</ul>}
  </section>;
}

function AddPersonPage({ m, t }: { m: Copy; t: AccessMessages }) {
  const { getAll, send } = useAccessApi();
  const load = useCallback(() => getAll<Role>(rolesPath), [getAll]);
  const { value, error: loadError } = useLoaded(load, t);
  const [email, setEmail] = useState("");
  const [roleId, setRoleId] = useState("");
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const [notice, setNotice] = useState("");
  async function save(event: FormEvent) {
    event.preventDefault(); setBusy(true); setError(""); setNotice("");
    try { await send("POST", `${rolesPath}/${encodeURIComponent(roleId)}/members`, { email: email.trim() }); setNotice(t.added(email.trim())); setEmail(""); }
    catch (reason) { setError(accessError(reason, t)); } finally { setBusy(false); }
  }
  if (!value) return <Pending error={loadError} m={m} />;
  return <section className="admin-section access-sheet">
    <header className="admin-form-page-title"><h3>{t.addPerson}</h3></header>
    {error && <p role="alert" className="form-status">{error}</p>}{notice && <p role="status" className="form-success">{notice}</p>}
    <form className="admin-card access-form" onSubmit={(event) => void save(event)}>
      <label className="field-label"><span>{t.email}</span><input required type="email" maxLength={190} autoComplete="off" value={email} onChange={(event) => setEmail(event.target.value)} /><small>{t.addMemberHint}</small></label>
      <label className="field-label"><span>{t.chooseRole}</span><select required value={roleId} onChange={(event) => setRoleId(event.target.value)}><option value="">{t.choose}</option>{value.filter((role) => role.active && role.editable).map((role) => <option key={role.id} value={role.id}>{role.name}</option>)}</select></label>
      <div className="inline-actions"><button className="button button-primary" disabled={busy}>{busy ? m.loading : t.giveRole}</button></div>
    </form>
  </section>;
}

function PersonPage({ id, m, t, onChanged }: { id: string; m: Copy; t: AccessMessages; onChanged: () => void }) {
  const { get, getAll, send } = useAccessApi();
  const path = `/api/v1/admin/users/${encodeURIComponent(id)}`;
  const load = useCallback(async () => { const [member, roles] = await Promise.all([get<TeamMember>(path), getAll<Role>(rolesPath)]); return { member, roles }; }, [get, getAll, path]);
  const { value, setValue, error: loadError } = useLoaded(load, t);
  const [roleIds, setRoleIds] = useState<string[]>([]);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const [notice, setNotice] = useState("");
  const member = value?.member;
  useEffect(() => { if (member) setRoleIds(member.roles.map((role) => role.id)); }, [member]);
  async function save(event: FormEvent) {
    event.preventDefault(); setBusy(true); setError(""); setNotice("");
    try {
      const updated = await send<TeamMember>("PUT", `${path}/roles`, { roleIds, version: member?.version });
      setValue((current) => current && { ...current, member: updated }); setNotice(t.saved); onChanged();
    } catch (reason) {
      setError(accessError(reason, t));
      if (reason instanceof ApiRequestError && reason.code === "changed_meanwhile") { try { setValue(await load()); } catch { /* The first message stays on screen. */ } }
    } finally { setBusy(false); }
  }
  if (!value || !member) return <Pending error={loadError} m={m} />;
  const held = new Set(member.roles.map((role) => role.id));
  return <section className="admin-section access-sheet">
    <header className="admin-form-page-title"><h3>{member.email}</h3>{!member.active && <span className="dash-badge dash-status-cancelled">{t.accountOff}</span>}</header>
    {error && <p role="alert" className="form-status">{error}</p>}{notice && <p role="status" className="form-success">{notice}</p>}
    <form className="admin-card access-form" onSubmit={(event) => void save(event)}>
      <fieldset className="access-roles"><legend>{t.personRoles}</legend><p>{t.personRolesHint}</p>{value.roles.filter((role) => role.active || held.has(role.id)).map((role) => <label className="checkbox-field" key={role.id}><input type="checkbox" disabled={busy || !role.editable} checked={roleIds.includes(role.id)} onChange={(event) => setRoleIds(event.target.checked ? [...roleIds, role.id] : roleIds.filter((value) => value !== role.id))} /><span>{role.name}{!role.active && ` (${t.off.toLowerCase()})`}</span></label>)}</fieldset>
      {roleIds.length === 0 && <p className="access-notice">{t.noRoleLeft}</p>}
      <div className="inline-actions"><button className="button button-primary" disabled={busy}>{busy ? m.loading : t.save}</button></div>
    </form>
  </section>;
}

type AccessView = "roles" | "members" | "alerts" | "activity";

/** Settings of the administration: roles, team members, order alerts and activity log. `form` is the record opened by the address. */
export function AccessManager({ locale, form, permissions, m, onChanged }: { locale: Locale; form: { resource: string; record: string } | null; permissions: string[]; m: Copy; onChanged: () => void }) {
  const t = getAccessMessages(locale);
  const can = (code: string) => permissions.includes(code);
  const [selected, setSelected] = useState<AccessView>("roles");
  const [createdId, setCreatedId] = useState("");
  const formView: AccessView | null = form ? (form.resource === "users" ? "members" : "roles") : null;
  useEffect(() => { if (formView) setSelected(formView); }, [formView]);
  const canAssign = can("users.assign_roles") && can("roles.read");
  const views = ([["roles", t.roles, can("roles.read")], ["members", t.team, canAssign], ["alerts", m.orderAlerts, can("commerce_settings.read")], ["activity", getActivityMessages(locale).tab, can("activity.read")]] as [AccessView, string, boolean][]).filter(([, , visible]) => visible);

  if (form) {
    if (!views.some(([view]) => view === formView)) return <p role="alert" className="form-status">{t.sectionDenied}</p>;
    if (formView === "members") return form.record === "new" ? <AddPersonPage m={m} t={t} /> : <PersonPage key={form.record} id={form.record} m={m} t={t} onChanged={onChanged} />;
    if (form.record === "new" && !can("roles.manage")) return <p role="alert" className="form-status">{t.notAllowed}</p>;
    return <RoleSheetPage key={form.record} id={form.record === "new" ? null : form.record} canManage={can("roles.manage")} canAssign={canAssign} justCreated={form.record === createdId} m={m} t={t} onChanged={onChanged} onCreated={setCreatedId} />;
  }
  const view = views.find(([key]) => key === selected)?.[0] ?? views[0]?.[0];
  return <div className="admin-access-workspace">
    {views.length > 1 && <nav className="admin-tabs" aria-label={m.adminSettings}>{views.map(([key, label]) => <button key={key} type="button" aria-current={view === key ? "page" : undefined} onClick={() => setSelected(key)}>{label}</button>)}</nav>}
    {view === "roles" && <RoleList canManage={can("roles.manage")} m={m} t={t} />}
    {view === "members" && <TeamList m={m} t={t} />}
    {view === "activity" && <ActivityManager canDisconnect={can("roles.manage")} locale={locale} m={m} />}
    {view === "alerts" && <OrderAlertSettingsManager canManage={can("commerce_settings.manage")} m={m} />}
  </div>;
}
