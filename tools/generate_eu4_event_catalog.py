#!/usr/bin/env python3
"""Generate recurring EU4 event catalogs and a Roblox-oriented adaptation.

The source is the installed EU4 script tree. The parser intentionally keeps
the original source location and compact trigger/effect summaries so the CSVs
remain useful without copying every large Paradox script block verbatim.
"""

from __future__ import annotations

import argparse
import csv
import re
from collections import Counter, defaultdict
from dataclasses import dataclass, field
from pathlib import Path
from typing import Iterable


TOKEN_RE = re.compile(r'"(?:\\.|[^"\\])*"|[A-Za-z0-9_:.+\-/]+|[{}=]')
EVENT_RE = re.compile(r"(country_event|province_event)\s*=\s*\{")
LOC_RE = re.compile(
    r'^\s*([A-Za-z0-9_.\-]+):\d+\s+"((?:\\.|[^"\\])*)"', re.MULTILINE
)
TAG_RE = re.compile(r"\b(?:tag|original_tag|is_or_was_tag)\s*=\s*(?:\{\s*)?([A-Z]{2,4})\b")
FILE_TAG_RE = re.compile(r"(?:^|[_-])([A-Z]{2,4})(?:[_-]|$)")
COUNTRY_TAG_RE = re.compile(r"^\s*([A-Z0-9]{2,4})\s*=\s*\"countries/", re.MULTILINE)


def strip_comments(text: str) -> str:
    """Remove Paradox comments while preserving line numbers and quoted text."""

    output: list[str] = []
    for line in text.splitlines(True):
        quoted = False
        escaped = False
        cut = None
        for index, char in enumerate(line):
            if escaped:
                escaped = False
                continue
            if char == "\\" and quoted:
                escaped = True
                continue
            if char == '"':
                quoted = not quoted
            elif char == "#" and not quoted:
                cut = index
                break
        output.append(line if cut is None else line[:cut] + "\n")
    return "".join(output)


def matching_brace(text: str, opening: int) -> int | None:
    depth = 0
    quoted = False
    escaped = False
    for index in range(opening, len(text)):
        char = text[index]
        if escaped:
            escaped = False
        elif char == "\\" and quoted:
            escaped = True
        elif char == '"':
            quoted = not quoted
        elif not quoted:
            if char == "{":
                depth += 1
            elif char == "}":
                depth -= 1
                if depth == 0:
                    return index
    return None


def tokenize(text: str) -> list[str]:
    return TOKEN_RE.findall(text)


def parse_fields(block: str) -> list[tuple[str, str]]:
    """Parse only the first level of a Paradox block."""

    tokens = tokenize(block)
    try:
        index = tokens.index("{") + 1
    except ValueError:
        return []

    fields: list[tuple[str, str]] = []
    while index < len(tokens) and tokens[index] != "}":
        key = tokens[index]
        index += 1
        if index >= len(tokens) or tokens[index] != "=":
            continue
        index += 1
        if index >= len(tokens):
            break
        if tokens[index] == "{":
            start = index
            depth = 0
            while index < len(tokens):
                if tokens[index] == "{":
                    depth += 1
                elif tokens[index] == "}":
                    depth -= 1
                    if depth == 0:
                        index += 1
                        break
                index += 1
            value = " ".join(tokens[start:index])
        else:
            value = tokens[index]
            index += 1
        fields.append((key, value))
    return fields


def scalar(fields: Iterable[tuple[str, str]], key: str) -> str | None:
    for name, value in fields:
        if name == key and not value.startswith("{"):
            return value.strip('"')
    return None


def blocks(fields: Iterable[tuple[str, str]], key: str) -> list[str]:
    return [value for name, value in fields if name == key and value.startswith("{")]


def localized_keys(fields: Iterable[tuple[str, str]], key: str) -> list[str]:
    """Collect scalar localization keys, including conditional nested blocks."""

    values: list[str] = []
    for name, value in fields:
        if name != key:
            continue
        if not value.startswith("{"):
            values.append(value.strip('"'))
            continue
        values.extend(localized_keys(parse_fields("wrapper = " + value), key))
    return list(dict.fromkeys(values))


def first_block(fields: Iterable[tuple[str, str]], key: str) -> str:
    values = blocks(fields, key)
    return values[0] if values else ""


def normalize(value: str, limit: int = 2400) -> str:
    compact = re.sub(r"\s+", " ", value).strip()
    if len(compact) > limit:
        return compact[: limit - 3] + "..."
    return compact


def top_scalars(block: str) -> list[tuple[str, str]]:
    return [(key, value) for key, value in parse_fields("wrapper = " + block) if not value.startswith("{")]


def top_keys(block: str) -> list[str]:
    return [key for key, _ in parse_fields("wrapper = " + block)]


def mtth_details(block: str) -> tuple[str, float | None, int]:
    values = dict(top_scalars(block))
    unit = next((unit for unit in ("days", "months", "years") if unit in values), "")
    try:
        amount = float(values[unit]) if unit else None
    except ValueError:
        amount = None
    modifiers = sum(1 for key in top_keys(block) if key == "modifier")
    if amount is None:
        return "", None, modifiers
    multiplier = {"days": 1, "months": 30, "years": 365}[unit]
    return f"{amount:g} {unit}", amount * multiplier, modifiers


def option_details(option_blocks: list[str]) -> tuple[str, str, str, int]:
    option_keys: list[str] = []
    ai_weights: list[str] = []
    effect_keys: list[str] = []
    triggers = 0
    ignored = {"name", "trigger", "ai_chance", "highlight", "allow", "tooltip", "custom_tooltip"}
    for option in option_blocks:
        fields = parse_fields("option = " + option)
        name = scalar(fields, "name") or "option"
        option_keys.append(name)
        if blocks(fields, "trigger"):
            triggers += 1
        ai = first_block(fields, "ai_chance")
        if ai:
            factor = scalar(parse_fields("ai_chance = " + ai), "factor") or "?"
            ai_weights.append(f"{name}:{factor}")
        current_effects: list[str] = []
        for key, _ in fields:
            if key not in ignored and key not in current_effects:
                current_effects.append(key)
        if current_effects:
            effect_keys.append(f"{name}=>{'|'.join(current_effects)}")
    return ";".join(option_keys), ";".join(ai_weights), ";".join(effect_keys), triggers


def localized_text(localization: dict[str, str], key: str | None) -> str:
    if not key:
        return ""
    return localization.get(key, "")


def unescape_localization(value: str) -> str:
    """Unescape the small set of escapes used by EU4 without corrupting UTF-8."""

    return (
        value.replace(r"\"", '"')
        .replace(r"\\", "\\")
        .replace(r"\n", "\n")
        .replace(r"\t", "\t")
    )


@dataclass
class Event:
    event_type: str
    event_id: str
    source_file: str
    source_line: int
    title_key: str = ""
    desc_key: str = ""
    trigger_raw: str = ""
    mtth_raw: str = ""
    mtth: str = ""
    mtth_days: float | None = None
    mtth_modifiers: int = 0
    option_keys: str = ""
    ai_weights: str = ""
    effects: str = ""
    option_triggers: int = 0
    triggered_only: bool = False
    fire_only_once: bool = False
    hidden: bool = False
    major: bool = False
    source_namespace: str = ""
    country_tags: set[str] = field(default_factory=set)
    dispatcher_refs: set[str] = field(default_factory=set)
    dispatcher_kinds: set[str] = field(default_factory=set)
    raw_block: str = ""

    @property
    def recurring(self) -> bool:
        return not self.fire_only_once

    @property
    def country_specific(self) -> bool:
        return bool(self.country_tags)

    @property
    def visible_popup(self) -> bool:
        return not self.hidden and bool(self.title_key) and bool(self.option_keys)


def extract_events(event_root: Path) -> list[Event]:
    events: list[Event] = []
    for path in sorted(event_root.rglob("*.txt")):
        source = strip_comments(path.read_text(encoding="utf-8-sig", errors="replace"))
        depth = 0
        quoted = False
        escaped = False
        index = 0
        while index < len(source):
            char = source[index]
            if escaped:
                escaped = False
                index += 1
                continue
            if char == "\\" and quoted:
                escaped = True
                index += 1
                continue
            if char == '"':
                quoted = not quoted
                index += 1
                continue
            if not quoted:
                if char == "{":
                    depth += 1
                    index += 1
                    continue
                if char == "}":
                    depth = max(depth - 1, 0)
                    index += 1
                    continue
                if depth == 0 and (index == 0 or source[index - 1] == "\n"):
                    match = EVENT_RE.match(source[index:])
                    if match:
                        start = index + match.start()
                        opening = index + match.end() - 1
                        ending = matching_brace(source, opening)
                        if ending is None:
                            break
                        block = source[start : ending + 1]
                        fields = parse_fields(block)
                        event_id = scalar(fields, "id")
                        if event_id:
                            trigger = first_block(fields, "trigger")
                            description_keys = localized_keys(fields, "desc")
                            mtth_block = first_block(fields, "mean_time_to_happen")
                            mtth, mtth_days, modifier_count = mtth_details(mtth_block)
                            option_names, ai_weights, effects, option_triggers = option_details(blocks(fields, "option"))
                            tags = {tag for tag in TAG_RE.findall(trigger) if tag not in {"ROOT", "FROM", "PREV", "THIS"}}
                            events.append(
                                Event(
                                    event_type=match.group(1),
                                    event_id=event_id,
                                    source_file=path.name,
                                    source_line=source[:start].count("\n") + 1,
                                    title_key=scalar(fields, "title") or "",
                                    desc_key=";".join(description_keys),
                                    trigger_raw=normalize(trigger),
                                    mtth_raw=normalize(mtth_block),
                                    mtth=mtth,
                                    mtth_days=mtth_days,
                                    mtth_modifiers=modifier_count,
                                    option_keys=option_names,
                                    ai_weights=ai_weights,
                                    effects=effects,
                                    option_triggers=option_triggers,
                                    triggered_only=scalar(fields, "is_triggered_only") == "yes",
                                    fire_only_once=scalar(fields, "fire_only_once") == "yes",
                                    hidden=scalar(fields, "hidden") == "yes" or scalar(fields, "hide_window") == "yes",
                                    major=scalar(fields, "major") == "yes",
                                    source_namespace=path.stem,
                                    country_tags=tags,
                                    raw_block=block,
                                )
                            )
                        index = ending + 1
                        depth = 0
                        continue
            index += 1
    return events


def load_localization(root: Path) -> dict[str, str]:
    values: dict[str, str] = {}
    localization_root = root / "localisation"
    if not localization_root.exists():
        return values
    for path in sorted(localization_root.rglob("*_l_english.yml")):
        text = path.read_text(encoding="utf-8-sig", errors="replace")
        for key, value in LOC_RE.findall(text):
            values.setdefault(key, unescape_localization(value))
    return values


def add_dispatchers(events: list[Event], root: Path) -> None:
    by_id = {event.event_id: event for event in events}
    common = root / "common"
    if not common.exists():
        return
    for path in common.rglob("*.txt"):
        text = strip_comments(path.read_text(encoding="utf-8-sig", errors="replace"))
        references = set(
            match.group(1)
            for match in re.finditer(r"(?:\bid\s*=\s*|\b\d+\s*=\s*)([A-Za-z0-9_.-]+)", text)
        )
        for event_id in references & by_id.keys():
            event = by_id[event_id]
            event.dispatcher_refs.add(path.name)
            if "random_events" in text:
                event.dispatcher_kinds.add("random_pool/on_action")
            if "on_" in path.name.lower() or "on_actions" in str(path).lower():
                event.dispatcher_kinds.add("on_action")
            else:
                event.dispatcher_kinds.add("scripted_call")


def load_country_tags(root: Path) -> set[str]:
    tags: set[str] = set()
    tag_root = root / "common" / "country_tags"
    if not tag_root.exists():
        return tags
    for path in tag_root.rglob("*.txt"):
        text = path.read_text(encoding="utf-8-sig", errors="replace")
        tags.update(COUNTRY_TAG_RE.findall(text))
    return tags


def source_tag_hints(events: list[Event], known_tags: set[str]) -> set[str]:
    tags = {tag for event in events for tag in event.country_tags} | known_tags
    country_name_hints = {
        "ottoman": "TUR", "turkish": "TUR", "english": "ENG", "british": "GBR", "french": "FRA",
        "dutch": "NED", "burgundian": "BUR", "danish": "DAN", "swedish": "SWE", "russian": "RUS",
        "muscovy": "MOS", "polish": "POL", "hungarian": "HUN", "austrian": "HAB", "austria": "HAB",
        "portuguese": "POR", "castilian": "CAS", "spanish": "SPA", "mamluk": "MAM", "ming": "MNG",
        "japanese": "JAP", "japan": "JAP", "korean": "KOR", "persian": "PER", "timurid": "TIM",
        "byzant": "BYZ", "papal": "PAP", "rome": "PAP", "german": "GER", "saxon": "SAX",
        "brandenburg": "BRA", "teutonic": "TEU", "livonian": "LIV", "aztec": "AZT", "inca": "INC",
        "ethiopian": "ETH", "malayan": "MAL", "norwegian": "NOR", "venetian": "VEN",
        "siamese": "SIA", "siam": "SIA", "ming": "MNG", "qing": "QNG",
    }
    for event in events:
        lower_name = event.source_file.lower()
        for match in FILE_TAG_RE.findall(event.source_file):
            if match in known_tags:
                event.country_tags.add(match)
        # Most flavor files use FlavorTUR/flavorJAP rather than separators.
        flavor_tail = re.search(r"flavor([A-Za-z0-9]+)", event.source_file, re.I)
        if flavor_tail:
            tail = flavor_tail.group(1).upper()
            for length in (4, 3, 2):
                candidate = tail[:length]
                if candidate in known_tags:
                    event.country_tags.add(candidate)
            # Combined namespaces such as flavorBRAPRU can contain two tags.
            for start in range(len(tail)):
                for length in (4, 3, 2):
                    candidate = tail[start : start + length]
                    if candidate in known_tags:
                        event.country_tags.add(candidate)
        for hint, tag in country_name_hints.items():
            if hint in lower_name and tag in known_tags:
                event.country_tags.add(tag)
        id_match = re.search(r"(?:flavor|historical|mission)[_.-]([a-z]{2,4})\b", event.event_id, re.I)
        if id_match and id_match.group(1).upper() in known_tags:
            event.country_tags.add(id_match.group(1).upper())
    return tags


def category(event: Event) -> str:
    haystack = f"{event.event_id} {event.source_file} {event.title_key} {event.effects} {event.trigger_raw}".lower()
    rules = (
        ("war", ("war", "battle", "siege", "peace", "truce", "casus_belli")),
        ("army_navy", ("army", "navy", "fleet", "regiment", "sailor", "ship")),
        ("trade", ("trade", "merchant", "tariff", "market")),
        ("economy", ("loan", "treasury", "income", "money", "tax", "inflation", "bankrupt")),
        ("diplomacy", ("alliance", "opinion", "relation", "vassal", "subject", "marriage", "diplom")),
        ("religion_culture", ("relig", "culture", "conversion", "faith", "heretic")),
        ("stability_society", ("stability", "unrest", "rebel", "estate", "prestige", "corruption")),
        ("province", ("province", "development", "autonomy", "building", "capital")),
        ("government", ("government", "republic", "monarchy", "parliament", "reform")),
        ("exploration_colony", ("colony", "colonial", "explor", "discover", "trade_company")),
    )
    for label, needles in rules:
        if any(needle in haystack for needle in needles):
            return label
    return "general"


def dispatch_label(event: Event) -> str:
    labels = set(event.dispatcher_kinds)
    if event.mtth and not event.triggered_only:
        labels.add("mtth_autonomo")
    if event.triggered_only:
        labels.add("triggered_only")
    return ";".join(sorted(labels)) or "source_call_only"


def roblox_systems(event: Event) -> str:
    keys = set(re.findall(r"[A-Za-z_][A-Za-z0-9_]*", event.effects.lower()))
    haystack = f"{event.event_id} {event.source_file} {event.trigger_raw} {event.effects}".lower()
    systems: list[str] = []
    mappings = (
        ("NationEconomyBook", ("money", "income", "loan", "treasury", "tax", "inflation", "bankrupt")),
        ("StabilityService", ("stability", "unrest", "prestige", "corruption")),
        ("WarService/WarExhaustionService", ("war", "battle", "siege", "peace", "truce", "war_exhaustion")),
        ("ArmyService/NavyService", ("army", "navy", "fleet", "regiment", "ship", "sailor")),
        ("TradeService", ("trade", "merchant", "tariff", "market")),
        ("AllianceService/VassalService", ("alliance", "opinion", "relation", "vassal", "subject", "diplom")),
        ("ProvinceState", ("province", "development", "autonomy", "building", "culture", "religion")),
        ("RebelService", ("rebel", "estate", "unrest")),
    )
    for system, needles in mappings:
        if any(needle in haystack or needle in keys for needle in needles):
            systems.append(system)
    return ";".join(dict.fromkeys(systems)) or "GameStateModule"


def adapted_trigger(event: Event) -> str:
    base = "Verificar no fechamento de cada mês"
    if event.triggered_only:
        base = "Disparar quando a ação/condição correspondente ocorrer"
    if event.trigger_raw:
        return f"{base}; condições equivalentes: {normalize(event.trigger_raw, 600)}"
    return base


def adapted_effect(event: Event) -> str:
    systems = roblox_systems(event)
    if event.effects:
        return f"Abrir modal e aplicar efeitos equivalentes via {systems}; opções: {normalize(event.effects, 500)}"
    return f"Abrir modal e aplicar efeitos via {systems}"


BASE_COLUMNS = [
    "event_id", "event_type", "title_key", "title_en", "desc_key", "desc_en", "source_file", "source_line",
    "country_tags", "scope", "recurrence", "triggered_only", "fire_only_once", "hidden", "major",
    "dispatch", "dispatcher_refs", "base_mtth", "base_mtth_days", "mtth_modifiers", "trigger_summary",
    "option_count", "option_keys", "option_text_en", "ai_option_weights", "option_trigger_count", "effect_summary", "category",
    "popup_candidate", "screen_visibility",
]


def base_row(event: Event, localization: dict[str, str], scope: str) -> dict[str, str]:
    return {
        "event_id": event.event_id,
        "event_type": event.event_type,
        "title_key": event.title_key,
        "title_en": localized_text(localization, event.title_key),
        "desc_key": event.desc_key,
        "desc_en": "; ".join(localized_text(localization, key) for key in event.desc_key.split(";") if key),
        "source_file": event.source_file,
        "source_line": str(event.source_line),
        "country_tags": ";".join(sorted(event.country_tags)),
        "scope": scope,
        "recurrence": "recorrente" if event.recurring else "uma_vez",
        "triggered_only": "sim" if event.triggered_only else "nao",
        "fire_only_once": "sim" if event.fire_only_once else "nao",
        "hidden": "sim" if event.hidden else "nao",
        "major": "sim" if event.major else "nao",
        "dispatch": dispatch_label(event),
        "dispatcher_refs": ";".join(sorted(event.dispatcher_refs)),
        "base_mtth": event.mtth,
        "base_mtth_days": f"{event.mtth_days:g}" if event.mtth_days is not None else "",
        "mtth_modifiers": str(event.mtth_modifiers),
        "trigger_summary": event.trigger_raw,
        "option_count": str(len(event.option_keys.split(";")) if event.option_keys else 0),
        "option_keys": event.option_keys,
        "option_text_en": "; ".join(localized_text(localization, key) for key in event.option_keys.split(";") if key),
        "ai_option_weights": event.ai_weights,
        "option_trigger_count": str(event.option_triggers),
        "effect_summary": event.effects,
        "category": category(event),
        "popup_candidate": "sim" if event.visible_popup else "nao",
        "screen_visibility": "popup_visivel" if event.visible_popup else "oculto_ou_sem_janela",
    }


ADAPTED_COLUMNS = BASE_COLUMNS + [
    "roblox_event_key", "roblox_title", "roblox_dispatch", "roblox_systems", "roblox_trigger",
    "roblox_effect", "roblox_ui", "implementation_status",
]


def adapted_row(event: Event, localization: dict[str, str]) -> dict[str, str]:
    row = base_row(event, localization, "geral_adaptado_roblox")
    title = localized_text(localization, event.title_key) or event.title_key or event.event_id
    row.update(
        {
            "roblox_event_key": f"eu4_{re.sub(r'[^A-Za-z0-9]+', '_', event.event_id).strip('_').lower()}",
            "roblox_title": f"{title} (evento geral)",
            "roblox_dispatch": "MonthHasChanged + verificação de elegibilidade",
            "roblox_systems": roblox_systems(event),
            "roblox_trigger": adapted_trigger(event),
            "roblox_effect": adapted_effect(event),
            "roblox_ui": "Modal central: título, descrição, imagem opcional e opções; uma escolha por evento",
            "implementation_status": "catalogado_para_implementacao",
        }
    )
    return row


def write_csv(path: Path, rows: list[dict[str, str]], columns: list[str]) -> None:
    path.parent.mkdir(parents=True, exist_ok=True)
    with path.open("w", encoding="utf-8-sig", newline="") as handle:
        writer = csv.DictWriter(handle, fieldnames=columns, extrasaction="ignore")
        writer.writeheader()
        writer.writerows(rows)


def write_readme(output: Path, source: Path, events: list[Event], country_rows: list[dict[str, str]], general_rows: list[dict[str, str]]) -> None:
    counts = Counter(category(event) for event in events if event.recurring)
    readme = f"""# Catálogo de eventos do EU4 para o projeto Roblox

Fonte analisada: `{source}`.

O catálogo foi gerado a partir dos arquivos de eventos instalados do EU4. Foram mantidos apenas eventos recorrentes (`fire_only_once` diferente de `yes`). Eventos `is_triggered_only` permanecem quando são recorrentes, mas a coluna `dispatch` mostra que eles dependem de uma chamada, ação ou pool.

`eventos_paises.csv` contém eventos com país identificado por tag no gatilho, no namespace ou no arquivo de origem.

`eventos_gerais.csv` contém eventos sem tag de país fixa. “Geral” significa que não há uma tag nacional fixa detectada; ainda pode haver restrições de religião, governo, província, DLC ou situação.

    `eventos_gerais_adaptados_roblox.csv` repete todos os eventos gerais e acrescenta o contrato inicial para o seu jogo: disparo no `MonthHasChanged`, sistemas Roblox candidatos, gatilho equivalente, efeito equivalente e layout da janela.

`eventos_todos.csv` é o inventário completo das 6.366 definições, incluindo eventos de uma vez. Use as duas colunas `scope` e `recurrence` para filtrar.

`eventos_popup_visiveis.csv` contém somente definições com título, opções e janela não marcada como oculta. Isso corresponde melhor ao conjunto de eventos que podem aparecer como janela na tela; `triggered_only` ainda pode exigir que uma missão, pool ou sistema os dispare.

Resumo:

- Eventos recorrentes classificados: {len(country_rows) + len(general_rows)}
- Países recorrentes: {len(country_rows)}
- Gerais recorrentes: {len(general_rows)}
- MTTH autônomo recorrente: {sum(1 for event in events if event.recurring and event.mtth and not event.triggered_only)}
- Somente disparados por chamada/pool: {sum(1 for event in events if event.recurring and event.triggered_only)}
- Categorias: {', '.join(f'{key}={value}' for key, value in sorted(counts.items()))}

Os campos `title_en` são a localização inglesa presente na instalação. A linha `source_file/source_line` aponta para a definição original, e os resumos preservam as chaves de trigger/efeito para conferência.
"""
    (output / "README.md").write_text(readme, encoding="utf-8")


def main() -> None:
    parser = argparse.ArgumentParser()
    parser.add_argument("--eu4-root", type=Path, required=True)
    parser.add_argument("--output", type=Path, required=True)
    args = parser.parse_args()

    events = extract_events(args.eu4_root / "events")
    localization = load_localization(args.eu4_root)
    add_dispatchers(events, args.eu4_root)
    source_tag_hints(events, load_country_tags(args.eu4_root))

    recurring = [event for event in events if event.recurring]
    all_events = sorted(events, key=lambda event: (event.event_id, event.source_file, event.source_line))
    country_events = sorted((event for event in recurring if event.country_specific), key=lambda event: (event.event_id, event.source_file, event.source_line))
    general_events = sorted((event for event in recurring if not event.country_specific), key=lambda event: (event.event_id, event.source_file, event.source_line))

    country_rows = [base_row(event, localization, "pais_especifico") for event in country_events]
    general_rows = [base_row(event, localization, "geral") for event in general_events]
    all_rows = [base_row(event, localization, "pais_especifico" if event.country_specific else "geral") for event in all_events]
    adapted_rows = [adapted_row(event, localization) for event in general_events]
    popup_events = sorted((event for event in events if event.visible_popup), key=lambda event: (event.event_id, event.source_file, event.source_line))
    popup_rows = [base_row(event, localization, "pais_especifico" if event.country_specific else "geral") for event in popup_events]

    args.output.mkdir(parents=True, exist_ok=True)
    write_csv(args.output / "eventos_todos.csv", all_rows, BASE_COLUMNS)
    write_csv(args.output / "eventos_popup_visiveis.csv", popup_rows, BASE_COLUMNS)
    write_csv(args.output / "eventos_paises.csv", country_rows, BASE_COLUMNS)
    write_csv(args.output / "eventos_gerais.csv", general_rows, BASE_COLUMNS)
    write_csv(args.output / "eventos_gerais_adaptados_roblox.csv", adapted_rows, ADAPTED_COLUMNS)
    write_readme(args.output, args.eu4_root, events, country_rows, general_rows)

    print(f"event_definitions={len(events)}")
    print(f"all_rows={len(all_rows)}")
    print(f"visible_popup_rows={len(popup_rows)}")
    print(f"recurring={len(recurring)}")
    print(f"country_specific={len(country_rows)}")
    print(f"general={len(general_rows)}")
    print(f"localization_keys={len(localization)}")
    print(f"output={args.output.resolve()}")


if __name__ == "__main__":
    main()
