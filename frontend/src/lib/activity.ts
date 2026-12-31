import { orderStatusNames } from "@/components/admin/dashboard";
import { getAccessMessages, type AccessAreaKey } from "./access-messages";
import type { ActivityMessages } from "./activity-messages";
import { formatPrice } from "./catalog";
import { getMessages, type Locale } from "./i18n";
import { storeEvent } from "./order-events";

export type ActivityChange = { field: string; kind: string; before: unknown; after: unknown; currency?: string };
export type ActivityLine = {
  id: string; at: string; category: string; action: string; source: string; actorType: "team" | "customer" | "visitor" | "system"; actorEmail: string | null; actorRoles: string | null;
  objectType: string; objectId: string | null; objectLabel: string | null; changes: ActivityChange[]; ip: string | null; device: string | null; country: string | null;
};

const shownInSentence = 60;
/** Every value is inserted as it is: a name holding "$&" or "{label}" must not change the sentence. */
const fill = (text: string, values: Record<string, string>) => text.replace(/\{(\w+)\}/g, (match, key: string) => values[key] ?? match);
const own = (record: Record<string, string>, key: string): string | undefined => Object.hasOwn(record, key) ? record[key] : undefined;

/** "price", "description (French)", "access to Orders" */
function fieldName(field: string, t: ActivityMessages, locale: Locale): [string, string] {
  const [base, ...rest] = field.split(".");
  const [article, name] = Object.hasOwn(t.fields, base) ? t.fields[base] : ["", base];
  if (rest.length === 0) return [article, name];
  if (base === "access") return [article, `${name} ${getAccessMessages(locale).areas[rest[0] as AccessAreaKey]?.name ?? rest[0]}`];
  if (base === "policy") return [article, `${name} ${own(t.policies, rest[0]) ?? rest[0]} (${own(t.languages, rest[1]) ?? rest[1]})`];
  return [article, own(t.languages, rest[0]) ? `${name} (${t.languages[rest[0]]})` : `${name} ${rest[0]}`];
}

export function changeName(change: ActivityChange, t: ActivityMessages, locale: Locale): string {
  const name = fieldName(change.field, t, locale)[1];
  return name.charAt(0).toLocaleUpperCase(locale) + name.slice(1);
}

function statusName(value: string, objectType: string, t: ActivityMessages, locale: Locale): string {
  if (value === "pending" && objectType === "payment") return t.paymentPending;
  if (value === "pending" && objectType === "product_review") return t.reviewPending;
  if (value === "pending" && objectType === "shipment") return t.shipmentPending;
  return own(t.statuses, value) ?? own(orderStatusNames[locale], value) ?? value;
}

export function changeValue(change: ActivityChange, side: "before" | "after", objectType: string, t: ActivityMessages, locale: Locale): string {
  const value = change[side];
  if (change.kind === "hidden") return t.hiddenValue;
  if (value === null || value === undefined || value === "" || (Array.isArray(value) && value.length === 0)) return t.nothing;
  if (Array.isArray(value)) return value.map(String).join(", ");
  if (change.kind === "bool") return value ? t.yes : t.no;
  if (change.kind === "money" && typeof value === "number") return formatPrice(value, change.currency ?? "XOF", locale);
  if (change.kind === "rate" && typeof value === "number") return formatPrice(value, "NGN", locale);
  if (change.kind === "number" && typeof value === "number") return value.toLocaleString(locale);
  // A day, without any time.
  if (change.field === "refundedOn") return new Date(String(value).slice(0, 10)).toLocaleDateString(locale === "fr" ? "fr-FR" : "en-GB", { timeZone: "UTC", day: "2-digit", month: "2-digit", year: "numeric" });
  if (change.kind === "date") return formatMoment(String(value), locale);
  if (change.kind === "code") return statusName(String(value), objectType, t, locale);
  if (change.field === "failureCode") return own(t.reasons, String(value)) ?? String(value);
  if (change.field === "alertLocale") return own(t.languages, String(value)) ?? String(value);
  if (change.field === "note") { const event = storeEvent(String(value), getMessages(locale)); if (event) return [event.label, event.note].filter(Boolean).join(". "); }
  return String(value);
}

export function formatMoment(value: string, locale: Locale): string {
  return new Date(value).toLocaleString(locale === "fr" ? "fr-FR" : "en-GB", { day: "2-digit", month: "2-digit", year: "numeric", hour: "2-digit", minute: "2-digit", second: "2-digit" });
}

/** One plain sentence for one line of the log. */
export function activitySentence(line: ActivityLine, t: ActivityMessages, locale: Locale): string {
  const label = line.objectLabel || line.objectId || "";
  const direct = own(t.actions, line.action);
  if (direct) return fill(direct, { label });
  const change = (field: string) => line.changes.find((item) => item.field === field);
  const total = (field: string) => { const found = change(field); return found ? changeValue(found, "after", line.objectType, t, locale) : ""; };
  if (line.action === "created" && line.objectType === "order") return fill(t.orderPlaced, { label, total: total("totalMinor") });
  if (line.action === "created" && line.objectType === "payment") return fill(t.paymentStarted, { label, total: total("amountMinor") });

  const [asSubject, afterOf] = Object.hasOwn(t.objects, line.objectType) ? t.objects[line.objectType] : ["{label}", "{label}"];
  if (line.action !== "updated" || line.changes.length === 0) return fill(line.action === "created" ? t.created : line.action === "deleted" ? t.deleted : t.updated, { object: fill(asSubject, { label }) });

  // What matters most is said first; the rest is in the details.
  const main = change("status") ?? change("priceMinor") ?? change("stockQuantity") ?? line.changes[0];
  const [article, name] = fieldName(main.field, t, locale);
  const short = (side: "before" | "after") => { const text = changeValue(main, side, line.objectType, t, locale); return text.length > shownInSentence ? `${text.slice(0, shownInSentence)}…` : text; };
  const values = { field: article + name, object: fill(afterOf, { label }), before: short("before"), after: short("after") };
  const isSetting = line.objectType === "setting";
  const sentence = main.kind === "hidden" ? fill(t.changedHidden, values) : fill(isSetting ? t.changedSetting : t.changedOne, values);
  const reason = main.field === "status" ? change("failureCode") : undefined;
  const said = reason?.after ? `${sentence}, ${changeValue(reason, "after", line.objectType, t, locale)}` : sentence;
  const others = line.changes.length - (reason ? 2 : 1);
  return others > 0 ? `${said} (${t.more(others)})` : said;
}

export function activityPerson(line: ActivityLine, t: ActivityMessages): string {
  if (line.actorType === "system") return t.system;
  return line.actorEmail ?? t.visitor;
}

/** Where a line of the system comes from, with the name of the server command. */
export function activityOrigin(line: ActivityLine, t: ActivityMessages): string {
  const [source, ...command] = line.source.split(":");
  return [own(t.systemSource, source), command.join(":")].filter(Boolean).join(" · ");
}

/** A cell never starts a formula in a spreadsheet, whatever a visitor typed. */
export function csvCell(value: string): string {
  return `"${(/^\s*[=+\-@\t\r|%]/.test(value) ? `'${value}` : value).replace(/"/g, '""')}"`;
}

export function activityCsv(lines: ActivityLine[], t: ActivityMessages, locale: Locale): string {
  const rows = lines.map((line) => [
    formatMoment(line.at, locale), activityPerson(line, t), own(t.personTypes, line.actorType) ?? line.actorType, line.actorRoles ?? "", activitySentence(line, t, locale), line.objectLabel ?? "",
    line.changes.map((change) => change.kind === "hidden" ? `${changeName(change, t, locale)}: ${t.hiddenValue}` : `${changeName(change, t, locale)}: ${changeValue(change, "before", line.objectType, t, locale)} → ${changeValue(change, "after", line.objectType, t, locale)}`).join(" | "),
    line.ip ?? "", line.device ?? "", line.country ?? "", line.source,
  ]);
  // Excel in French reads semicolons as columns.
  return `\uFEFF${[t.csv, ...rows].map((row) => row.map(csvCell).join(locale === "fr" ? ";" : ",")).join("\r\n")}`;
}
