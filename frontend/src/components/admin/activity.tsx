"use client";

import { Fragment, useCallback, useEffect, useState, type FormEvent } from "react";
import { getActivityMessages, type ActivityMessages } from "@/lib/activity-messages";
import { activityCsv, activityOrigin, activityPerson, activitySentence, changeName, changeValue, formatMoment, type ActivityLine } from "@/lib/activity";
import type { Locale } from "@/lib/i18n";
import { ApiRequestError, useSession } from "@/lib/session";
import type { Copy } from "./shared";

type LogPage = { items: ActivityLine[]; total: number; pages: number; people: string[]; viewer: { ip: string | null; behindUnknownProxy: boolean } };
type TeamSession = { id: string; email: string; own: boolean; current: boolean; startedAt: string | null; lastSeenAt: string; ip: string | null; device: string | null };
type Filters = { person: string; type: string; from: string; to: string; q: string };

const path = "/api/v1/admin/activity";
const noFilters: Filters = { person: "", type: "", from: "", to: "", q: "" };

/** Days are those of the reader: the API receives exact moments. */
function query(filters: Filters, page?: number): string {
  const params = new URLSearchParams();
  if (page) params.set("page", String(page));
  for (const key of ["person", "type", "q"] as const) if (filters[key].trim()) params.set(key, filters[key].trim());
  if (filters.from) params.set("from", new Date(`${filters.from}T00:00:00`).toISOString());
  if (filters.to) { const end = new Date(`${filters.to}T00:00:00`); end.setDate(end.getDate() + 1); params.set("to", end.toISOString()); }
  return params.toString();
}

export function ActivityManager({ canDisconnect, locale, m }: { canDisconnect: boolean; locale: Locale; m: Copy }) {
  const t = getActivityMessages(locale);
  const [view, setView] = useState<"history" | "sessions">("history");
  return <section className="admin-section activity">
    <header className="admin-section-heading"><div><h2>{t.tab}</h2><p>{view === "history" ? t.note : t.sessionsNote}</p></div></header>
    <div className="adm-tabs adm-tabs-standalone activity-views">{(["history", "sessions"] as const).map((key) => <button key={key} type="button" className={view === key ? "on" : ""} aria-pressed={view === key} onClick={() => setView(key)}>{t[key]}</button>)}</div>
    {view === "history" ? <History locale={locale} m={m} t={t} /> : <Sessions canDisconnect={canDisconnect} locale={locale} m={m} t={t} />}
  </section>;
}

function History({ locale, m, t }: { locale: Locale; m: Copy; t: ActivityMessages }) {
  const { request } = useSession();
  const [filters, setFilters] = useState(noFilters);
  const [words, setWords] = useState("");
  const [page, setPage] = useState(1);
  const [log, setLog] = useState<LogPage | null>(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState("");
  const [notice, setNotice] = useState("");
  const [open, setOpen] = useState<string | null>(null);

  useEffect(() => {
    let current = true;
    setLoading(true);
    request<LogPage>(`${path}?${query(filters, page)}`, {}, { requiresAuth: true })
      .then((result) => { if (current) { setLog(result); setError(""); } })
      .catch(() => { if (current) setError(t.failed); })
      .finally(() => { if (current) setLoading(false); });
    return () => { current = false; };
  }, [filters, page, request, t]);

  function filter(change: Partial<Filters>) { setFilters((now) => ({ ...now, ...change })); setPage(1); setOpen(null); setNotice(""); }
  function submit(event: FormEvent) { event.preventDefault(); filter({ q: words }); }

  async function exportLines() {
    setNotice("");
    try {
      const result = await request<{ items: ActivityLine[]; total: number; limit: number }>(`${path}/export?${query(filters)}`, {}, { requiresAuth: true });
      const url = URL.createObjectURL(new Blob([activityCsv(result.items, t, locale)], { type: "text/csv;charset=utf-8" }));
      const link = document.createElement("a");
      link.href = url;
      link.download = `activity-${new Date().toISOString().slice(0, 10)}.csv`;
      document.body.append(link);
      link.click();
      link.remove();
      URL.revokeObjectURL(url);
      if (result.total > result.limit) setNotice(t.exportLimit(result.limit));
    } catch { setError(t.failed); }
  }

  const filtered = Object.values(filters).some(Boolean);
  return <>
    <form className="admin-card activity-filters" role="search" onSubmit={submit}>
      <label className="field-label">{t.person}<select value={filters.person} onChange={(event) => filter({ person: event.target.value })}>
        <option value="">{t.people.all}</option>{["team", "customer", "system", "visitor"].map((key) => <option key={key} value={key}>{t.people[key]}</option>)}
        {log && log.people.length > 0 && <optgroup label={t.people.team}>{log.people.map((email) => <option key={email} value={email}>{email}</option>)}</optgroup>}
      </select></label>
      <label className="field-label">{t.type}<select value={filters.type} onChange={(event) => filter({ type: event.target.value })}>{Object.entries(t.types).map(([key, name]) => <option key={key} value={key === "all" ? "" : key}>{name}</option>)}</select></label>
      <label className="field-label">{t.from}<input type="date" value={filters.from} max={filters.to || undefined} onChange={(event) => filter({ from: event.target.value })} /></label>
      <label className="field-label">{t.to}<input type="date" value={filters.to} min={filters.from || undefined} onChange={(event) => filter({ to: event.target.value })} /></label>
      <label className="field-label activity-search">{t.search}<input type="search" maxLength={100} value={words} onChange={(event) => setWords(event.target.value)} /></label>
      <button className="button button-primary">{t.searchButton}</button>
      {filtered && <button type="button" className="activity-link" onClick={() => { setWords(""); filter(noFilters); }}>{t.clear}</button>}
    </form>
    {error && <p role="alert" className="form-status">{error}</p>}{notice && <p role="status" className="access-notice">{notice}</p>}
    <div className="admin-table-card" aria-busy={loading}>
      <div className="admin-table-toolbar"><span className="admin-table-count" role="status">{log ? t.count(log.total) : m.loading}</span><button type="button" className="activity-link" disabled={!log?.total} onClick={() => void exportLines()}>{t.export}</button></div>
      {log && log.items.length === 0 && <p className="activity-empty">{t.empty}</p>}
      {log && log.items.length > 0 && <table className="activity-table"><caption className="visually-hidden">{t.tab}</caption>
        <thead><tr>{[t.when, t.who, t.what, t.where].map((title) => <th scope="col" key={title}>{title}</th>)}<th scope="col"><span className="visually-hidden">{t.details}</span></th></tr></thead>
        <tbody>{log.items.map((line) => <Fragment key={line.id}>
          <tr className={line.action.startsWith("login_") ? "is-refused" : undefined}>
            <td className="activity-when"><time dateTime={line.at}>{formatMoment(line.at, locale)}</time></td>
            <td className="activity-who">{activityPerson(line, t)}{line.actorType === "system" && <small>{activityOrigin(line, t)}</small>}</td>
            <td className="activity-what">{activitySentence(line, t, locale)}</td>
            <td className="activity-where">{line.ip && <>{line.device ?? t.unknownDevice}<small>{line.ip}</small></>}</td>
            <td className="activity-more"><button type="button" className="activity-link" aria-expanded={open === line.id} aria-controls={`activity-${line.id}`} onClick={() => setOpen(open === line.id ? null : line.id)}>{open === line.id ? t.hide : t.details}</button></td>
          </tr>
          {open === line.id && <tr className="activity-details" id={`activity-${line.id}`}><td colSpan={5}><Details line={line} locale={locale} t={t} /></td></tr>}
        </Fragment>)}</tbody>
      </table>}
      {log && log.pages > 1 && <nav className="activity-pages" aria-label={t.tab}><button type="button" className="activity-link" disabled={page <= 1 || loading} onClick={() => { setPage(page - 1); setOpen(null); }}>{t.previous}</button><span>{t.page(page, log.pages)}</span><button type="button" className="activity-link" disabled={page >= log.pages || loading} onClick={() => { setPage(page + 1); setOpen(null); }}>{t.next}</button></nav>}
    </div>
    {log && <p className="activity-ip">{t.yourIp} <b>{log.viewer.ip ?? "?"}</b>. {log.viewer.behindUnknownProxy ? t.proxyWarning : t.yourIpHint}</p>}
  </>;
}

function Details({ line, locale, t }: { line: ActivityLine; locale: Locale; t: ActivityMessages }) {
  return <div className="activity-detail">
    {line.changes.length > 0 && <table><thead><tr><th scope="col">{t.field}</th><th scope="col">{t.before}</th><th scope="col">{t.after}</th></tr></thead>
      <tbody>{line.changes.map((change) => <tr key={change.field}><th scope="row">{changeName(change, t, locale)}</th>{change.kind === "hidden" ? <td colSpan={2}>{t.hiddenValue}</td> : <><td data-label={t.before}>{changeValue(change, "before", line.objectType, t, locale)}</td><td data-label={t.after}>{changeValue(change, "after", line.objectType, t, locale)}</td></>}</tr>)}</tbody></table>}
    <dl>
      {line.actorRoles && <><dt>{t.roles}</dt><dd>{line.actorRoles}</dd></>}
      {line.ip && <><dt>{t.ip}</dt><dd>{line.ip}</dd><dt>{t.device}</dt><dd>{line.device ?? t.unknownDevice}</dd><dt>{t.country}</dt><dd>{line.country ? new Intl.DisplayNames([locale], { type: "region" }).of(line.country) : t.unknownCountry}</dd></>}
      {line.objectId && <><dt>{t.reference}</dt><dd>{line.objectId}</dd></>}
    </dl>
  </div>;
}

function Sessions({ canDisconnect, locale, m, t }: { canDisconnect: boolean; locale: Locale; m: Copy; t: ActivityMessages }) {
  const { request } = useSession();
  const [sessions, setSessions] = useState<TeamSession[] | null>(null);
  const [asked, setAsked] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const [notice, setNotice] = useState("");
  const load = useCallback(() => request<TeamSession[]>(`${path}/sessions`, {}, { requiresAuth: true }).then(setSessions).catch(() => setError(t.failed)), [request, t]);
  useEffect(() => { void load(); }, [load]);

  async function disconnect(id: string) {
    setBusy(true); setError(""); setNotice("");
    try {
      await request(`${path}/sessions/${id}`, { method: "DELETE" }, { requiresAuth: true });
      setNotice(t.disconnected);
    } catch (reason) {
      setError(t.errors[reason instanceof ApiRequestError ? reason.code ?? "" : ""] ?? t.failed);
    }
    setAsked(null);
    await load();
    setBusy(false);
  }

  return <>
    {error && <p role="alert" className="form-status">{error}</p>}{notice && <p role="status" className="form-success">{notice}</p>}
    {!sessions ? !error && <p role="status" className="admin-loading-inline">{m.loading}</p> : sessions.length === 0 ? <p className="activity-empty">{t.noSessions}</p> : <ul className="activity-sessions">{sessions.map((session) => <li key={session.id}>
      <div><strong>{session.email}</strong>{session.current && <span className="dash-badge dash-status-delivered">{t.thisDevice}</span>}<span>{session.device ?? t.unknownDevice}{session.ip && ` · ${session.ip}`}</span></div>
      <dl><dt>{t.signedIn}</dt><dd>{session.startedAt ? formatMoment(session.startedAt, locale) : t.unknownDate}</dd><dt>{t.lastSeen}</dt><dd>{formatMoment(session.lastSeenAt, locale)}</dd></dl>
      {canDisconnect && !session.current && (asked === session.id
        ? <span className="activity-confirm"><button type="button" className="button button-primary" disabled={busy} onClick={() => void disconnect(session.id)}>{t.confirmDisconnect}</button><button type="button" className="activity-link" disabled={busy} onClick={() => setAsked(null)}>{t.cancel}</button></span>
        : <button type="button" className="activity-link" disabled={busy} onClick={() => setAsked(session.id)}>{t.disconnect}</button>)}
    </li>)}</ul>}
  </>;
}
