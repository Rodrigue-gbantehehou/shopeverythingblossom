import type { getMessages } from "./i18n";

/** Readable text of the notes that the API writes for a cancellation or a refund. Null for any other note. */
export function storeEvent(note: string, m: ReturnType<typeof getMessages>): { label: string; note: string | null } | null {
  const cancelled = /^Order cancelled by the store\. Articles returned to stock: (\d+)\. Reason: ([\s\S]*)$/.exec(note);
  if (cancelled) return { label: m.orderEventCancelled, note: `${m.orderEventCancelledReason.replace("{reason}", () => cancelled[2])} ${cancelled[1] === "0" ? m.orderEventNoStock : m.orderEventStockBack.replace("{count}", cancelled[1])}` };
  if (note.startsWith("Payment received after the cancellation")) return { label: m.orderEventPaidAfterCancellation, note: m.orderEventPaidAfterCancellationNote.replace("{reference}", /\((.+?)\)/.exec(note)?.[1] ?? "") };
  if (note === "Refund recorded by the store.") return { label: m.orderEventRefunded, note: null };
  return null;
}
