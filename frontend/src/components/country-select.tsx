"use client";

import { useMemo, useSyncExternalStore } from "react";
import type { Locale } from "@/lib/i18n";

/** ISO 3166-1 codes. The browser gives the names in the language of the page. */
const codes = "AD AE AF AG AI AL AM AO AR AS AT AU AW AX AZ BA BB BD BE BF BG BH BI BJ BL BM BN BO BQ BR BS BT BW BY BZ CA CC CD CF CG CH CI CK CL CM CN CO CR CU CV CW CX CY CZ DE DJ DK DM DO DZ EC EE EG EH ER ES ET FI FJ FK FM FO FR GA GB GD GE GF GG GH GI GL GM GN GP GQ GR GT GU GW GY HK HN HR HT HU ID IE IL IM IN IO IQ IR IS IT JE JM JO JP KE KG KH KI KM KN KP KR KW KY KZ LA LB LC LI LK LR LS LT LU LV LY MA MC MD ME MF MG MH MK ML MM MN MO MP MQ MR MS MT MU MV MW MX MY MZ NA NC NE NF NG NI NL NO NP NR NU NZ OM PA PE PF PG PH PK PL PM PN PR PS PT PW PY QA RE RO RS RU RW SA SB SC SD SE SG SH SI SJ SK SL SM SN SO SR SS ST SV SX SY SZ TC TD TG TH TJ TK TL TM TN TO TR TT TV TW TZ UA UG US UY UZ VA VC VE VG VI VN VU WF WS YE YT ZA ZM ZW".split(" ");
/** Most customers live here. */
const first = ["BJ", "NG"];
const subscribe = () => () => {};

export function CountrySelect({ locale, placeholder, value, onChange }: { locale: Locale; placeholder: string; value: string; onChange: (code: string) => void }) {
  // The server and the browser can name or sort countries differently, so the list is filled in the browser.
  const inBrowser = useSyncExternalStore(subscribe, () => true, () => false);
  const names = useMemo(() => {
    if (!inBrowser) return null;
    const display = new Intl.DisplayNames(locale, { type: "region" });
    const entry = (code: string) => ({ code, name: display.of(code) ?? code });
    return { first: first.map(entry), others: codes.filter((code) => !first.includes(code)).map(entry).sort((a, b) => a.name.localeCompare(b.name, locale)) };
  }, [inBrowser, locale]);
  const option = ({ code, name }: { code: string; name: string }) => <option key={code} value={code}>{name}</option>;

  return <select autoComplete="country" required value={value} onChange={(event) => onChange(event.target.value)}>
    <option value="">{placeholder}</option>
    {names && <>{names.first.map(option)}<hr />{names.others.map(option)}</>}
  </select>;
}
