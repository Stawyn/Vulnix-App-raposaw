"""Build a universal, data-driven popup catalog for the Roblox strategy game.

The input is the already parsed EU4 popup catalog. This pass deliberately keeps
the EU4 source text and rules visible, while adding a Roblox implementation
contract instead of pretending that every Paradox trigger is executable Lua.
"""

from __future__ import annotations

import argparse
import csv
import json
import math
import re
from pathlib import Path
from typing import Iterable


TAG_TOKEN_RE = re.compile(r"(?<![A-Za-z0-9_])([A-Z][A-Z0-9]{1,3})(?![A-Za-z0-9_])")
EVENT_BLOCK_RE = re.compile(r"\b(?:country_event|province_event)\s*=\s*\{")
ASSIGNMENT_KEY_RE = re.compile(r"(?<![A-Za-z0-9_])([a-z][a-z0-9_]*)\s*=")
EFFECT_KEY_RE = re.compile(r"(?:=>|\|)([a-z][a-z0-9_]*)")
NUMBER_UNIT_RE = re.compile(r"([0-9]+(?:\.[0-9]+)?)\s*(days?|months?|years?)", re.I)
FACTOR_RE = re.compile(r"\bfactor\s*=\s*(-?[0-9]+(?:\.[0-9]+)?)")


# These are labels which can be evaluated directly or via one of the existing
# server systems in the Roblox project. Unknown keys stay visible in
# ``roblox_manual_rules`` and make the row require manual mapping.
TRIGGER_MAP = {
    "stability": "country.Stability",
    "prestige": "country.Prestige",
    "legitimacy": "country.Legitimacy",
    "republican_tradition": "country.RepublicanTradition",
    "devotion": "country.Devotion",
    "horde_unity": "country.HordeUnity",
    "meritocracy": "country.Meritocracy",
    "tribal_allegiance": "country.TribalAllegiance",
    "karma": "country.Karma",
    "mandate": "country.Mandate",
    "corruption": "country.Corruption",
    "inflation": "country.Inflation",
    "war_exhaustion": "country.WarExhaustion",
    "is_at_war": "country.AtWar",
    "is_subject": "country.IsSubject",
    "is_vassal": "country.IsVassal",
    "is_march": "country.IsMarch",
    "is_colony": "country.IsColony",
    "is_revolution_target": "country.IsRevolutionTarget",
    "is_revolutionary": "country.IsRevolutionary",
    "is_emperor": "country.IsEmperor",
    "is_papal_controller": "country.IsPapalController",
    "is_hegemon": "country.IsHegemon",
    "is_great_power": "country.IsGreatPower",
    "is_rival": "country.IsRival",
    "is_enemy": "country.IsEnemy",
    "is_allied_with": "Diplomacy.IsAlliedWith",
    "is_guaranteed_by": "Diplomacy.IsGuaranteedBy",
    "is_ally": "Diplomacy.IsAlly",
    "religion": "country.Religion",
    "religion_group": "country.ReligionGroup",
    "culture": "country.Culture",
    "culture_group": "country.CultureGroup",
    "government": "country.Government",
    "government_rank": "country.GovernmentRank",
    "has_reform": "country.GovernmentReforms",
    "has_idea_group": "country.IdeaGroups",
    "has_idea": "country.Ideas",
    "adm_tech": "country.Tech.Administrative",
    "dip_tech": "country.Tech.Diplomatic",
    "mil_tech": "country.Tech.Military",
    "num_of_loans": "country.Loans",
    "num_of_cities": "country.CityCount",
    "num_of_ports": "country.PortCount",
    "money": "country.Treasury",
    "years_of_income": "country.IncomeCapacity",
    "tax_income": "country.TaxIncome",
    "trade_income": "country.TradeIncome",
    "manpower": "country.Manpower",
    "sailors": "country.Sailors",
    "army_size": "country.ArmySize",
    "navy_size": "country.NavySize",
    "has_country_flag": "country.EventFlags",
    "has_global_flag": "game.GlobalFlags",
    "has_country_modifier": "country.Modifiers",
    "has_province_modifier": "province.Modifiers",
    "has_estate": "country.Estates",
    "estate_loyalty": "country.Estates.Loyalty",
    "estate_influence": "country.Estates.Influence",
    "exists": "game.CountryExists",
    "is_year": "game.CurrentYear",
    "is_month": "game.CurrentMonth",
    "is_leader": "country.Leaders",
    "is_monarch": "country.Monarch",
    "is_heir": "country.Heir",
    "is_ruler": "country.Ruler",
    "has_female_ruler": "country.Ruler.IsFemale",
    "owns": "ProvinceState.OwnedBy(country)",
    "owns_core_province": "ProvinceState.HasCore(country)",
    "has_core": "ProvinceState.HasCore(country)",
    "is_core": "ProvinceState.HasCore(country)",
    "has_claim": "ProvinceState.HasClaim(country)",
    "has_permanent_claim": "ProvinceState.HasPermanentClaim(country)",
    "any_owned_province": "ProvinceState.AnyOwned(country)",
    "any_core_province": "ProvinceState.AnyCore(country)",
    "any_subject_country": "Diplomacy.AnySubject(country)",
    "any_neighbor_country": "Diplomacy.AnyNeighbor(country)",
    "any_country": "GameState.AnyCountry()",
    "capital_scope": "ProvinceState.GetCapital(country)",
    "continent": "province.Continent",
    "region": "province.Region",
    "area": "province.Area",
    "colonial_region": "province.ColonialRegion",
    "trade_node": "TradeService.Node",
    "trade": "TradeService.State",
    "has_dlc": "game.Ruleset",
    "normal_or_historical_nations": "country.IsNormalOrHistorical",
    "is_former_colonial_nation": "country.WasColonialNation",
    "is_colonial_nation_of": "Diplomacy.IsColonialNationOf",
    "is_subject_of": "Diplomacy.IsSubjectOf",
    "owns_or_non_sovereign_subject_of": "Diplomacy.OwnsOrSubjectOwns",
    "has_war_with": "WarService.HasWarWith",
    "has_truce_with": "WarService.HasTruceWith",
    "has_any_disaster": "GameState.HasDisaster",
    "disaster": "GameState.Disaster",
    "has_active_fervor": "country.Fervor",
    "has_policy": "country.Policies",
    "has_mission": "country.Missions",
    "has_completed_mission": "country.CompletedMissions",
    "has_institution": "country.Institutions",
    "embraced_institution": "country.EmbracedInstitutions",
    "has_building": "ProvinceState.Buildings",
    "has_province_flag": "province.EventFlags",
    "has_province_modifier": "province.Modifiers",
    "is_owned_by": "ProvinceState.Owner",
    "is_owned_by_core": "ProvinceState.OwnerCore",
}

TRIGGER_STRUCTURAL = {"and", "or", "not", "limit", "root", "from", "this", "prev"}
TRIGGER_VALUE_WORDS = {"yes", "no", "true", "false", "root", "from", "this", "prev"}

EFFECT_SYSTEMS = {
    "add_stability": "StabilityService",
    "remove_stability": "StabilityService",
    "change_stability": "StabilityService",
    "add_prestige": "NationEconomyBook",
    "add_legitimacy": "NationEconomyBook",
    "add_republican_tradition": "NationEconomyBook",
    "add_devotion": "NationEconomyBook",
    "add_horde_unity": "NationEconomyBook",
    "add_meritocracy": "NationEconomyBook",
    "add_money": "NationEconomyBook",
    "add_years_of_income": "NationEconomyBook",
    "add_treasury": "NationEconomyBook",
    "add_war_exhaustion": "WarService",
    "remove_war_exhaustion": "WarService",
    "declare_war": "WarService",
    "end_war": "WarService",
    "white_peace": "WarService",
    "create_general": "ArmyService",
    "create_admiral": "NavyService",
    "add_army_tradition": "ArmyService",
    "add_navy_tradition": "NavyService",
    "add_manpower": "ArmyService",
    "add_sailors": "NavyService",
    "create_unit": "ArmyService",
    "create_units": "ArmyService",
    "add_merchant": "TradeService",
    "add_trade_power": "TradeService",
    "change_trade_power": "TradeService",
    "change_trade_goods": "TradeService",
    "change_trade_node": "TradeService",
    "add_opinion": "AllianceService",
    "remove_opinion": "AllianceService",
    "create_alliance": "AllianceService",
    "break_alliance": "AllianceService",
    "vassalize": "VassalService",
    "release": "VassalService",
    "annex": "VassalService",
    "add_unrest": "RebelService",
    "remove_unrest": "RebelService",
    "spawn_rebels": "RebelService",
    "create_rebel": "RebelService",
    "add_core": "ProvinceState",
    "remove_core": "ProvinceState",
    "add_claim": "ProvinceState",
    "add_permanent_claim": "ProvinceState",
    "cede_province": "ProvinceState",
    "transfer_province": "ProvinceState",
    "change_development": "ProvinceState",
    "add_base_tax": "ProvinceState",
    "add_base_production": "ProvinceState",
    "add_base_manpower": "ProvinceState",
    "change_culture": "ProvinceState",
    "change_religion": "ProvinceState",
    "add_autonomy": "ProvinceState",
    "set_autonomy": "ProvinceState",
    "build_building": "ProvinceState",
    "add_country_modifier": "GameStateModule",
    "remove_country_modifier": "GameStateModule",
    "add_province_modifier": "GameStateModule",
    "remove_province_modifier": "GameStateModule",
    "set_country_flag": "GameStateModule",
    "clr_country_flag": "GameStateModule",
    "set_global_flag": "GameStateModule",
    "clr_global_flag": "GameStateModule",
    "change_variable": "GameStateModule",
    "set_variable": "GameStateModule",
    "change_country_name": "GameStateModule",
    "change_tag": "GameStateModule",
}


def compact(value: str) -> str:
    return re.sub(r"\s+", " ", (value or "")).strip()


def read_country_tags(eu4_root: Path) -> set[str]:
    tags: set[str] = set()
    folder = eu4_root / "common" / "country_tags"
    for path in folder.glob("*.txt"):
        text = path.read_text(encoding="utf-8-sig", errors="ignore")
        tags.update(re.findall(r"\b([A-Z][A-Z0-9]{1,3})\s*=", text))
    return tags


def balanced_block(text: str, open_index: int) -> str:
    depth = 0
    in_string = False
    escaped = False
    in_comment = False
    for index in range(open_index, len(text)):
        char = text[index]
        if in_comment:
            if char == "\n":
                in_comment = False
            continue
        if in_string:
            if escaped:
                escaped = False
            elif char == "\\":
                escaped = True
            elif char == '"':
                in_string = False
            continue
        if char == "#":
            in_comment = True
            continue
        if char == '"':
            in_string = True
            continue
        if char == "{":
            depth += 1
        elif char == "}":
            depth -= 1
            if depth == 0:
                return text[open_index : index + 1]
    return text[open_index:]


def find_event_block(events_root: Path, source_file: str, event_id: str) -> str:
    for path in events_root.rglob(source_file):
        if not path.is_file() or path.suffix.lower() != ".txt":
            continue
        text = path.read_text(encoding="utf-8-sig", errors="ignore")
        for match in EVENT_BLOCK_RE.finditer(text):
            block = balanced_block(text, text.find("{", match.start()))
            if re.search(r"\bid\s*=\s*" + re.escape(event_id) + r"\b", block):
                return block
    return ""


def extract_mtth_rules(block: str) -> tuple[str, list[dict[str, str]]]:
    match = re.search(r"\bmean_time_to_happen\s*=\s*\{", block)
    if not match:
        return "", []
    open_index = block.find("{", match.start())
    mtth = balanced_block(block, open_index)
    base_match = NUMBER_UNIT_RE.search(mtth)
    base = compact(base_match.group(0)) if base_match else ""
    modifiers: list[dict[str, str]] = []
    for modifier_match in re.finditer(r"\bmodifier\s*=\s*\{", mtth):
        modifier = balanced_block(mtth, mtth.find("{", modifier_match.start()))
        factor_match = FACTOR_RE.search(modifier)
        if not factor_match:
            continue
        condition = compact(FACTOR_RE.sub("", modifier, count=1))
        modifiers.append({"factor": factor_match.group(1), "condition": condition})
    return base, modifiers


def parse_days(value: str, fallback: str = "") -> float | None:
    raw = value or ""
    match = NUMBER_UNIT_RE.search(raw)
    if not match and raw.strip():
        # The existing EU4 catalog stores base_mtth_days as a numeric value
        # without a unit. That field is already expressed in days.
        numeric = re.fullmatch(r"[0-9]+(?:\.[0-9]+)?", raw.strip())
        if numeric:
            return float(numeric.group(0))
    if not match:
        raw = fallback or ""
        match = NUMBER_UNIT_RE.search(raw)
    if not match:
        return None
    amount = float(match.group(1))
    unit = match.group(2).lower()
    if unit.startswith("year"):
        return amount * 365.25
    if unit.startswith("month"):
        return amount * 30.0
    return amount


def percent(value: float | None) -> str:
    if value is None:
        return ""
    return f"{value * 100:.6f}".rstrip("0").rstrip(".")


def fixed_country_refs(row: dict[str, str], tags: set[str]) -> set[str]:
    fields = " ".join(
        row.get(key, "")
        for key in ("country_tags", "trigger_summary", "effect_summary", "dispatch", "dispatcher_refs", "option_keys")
    )
    return set(TAG_TOKEN_RE.findall(fields)) & tags


def trigger_keys(trigger: str) -> set[str]:
    keys = set(ASSIGNMENT_KEY_RE.findall(trigger or ""))
    return {key for key in keys if key not in TRIGGER_VALUE_WORDS}


def mapped_trigger(trigger: str) -> tuple[str, list[str]]:
    converted = trigger or ""
    for source, target in sorted(TRIGGER_MAP.items(), key=lambda item: -len(item[0])):
        converted = re.sub(r"(?<![A-Za-z0-9_])" + re.escape(source) + r"(?![A-Za-z0-9_])", target, converted)
    keys = trigger_keys(trigger)
    manual = sorted(key for key in keys if key not in TRIGGER_MAP and key not in TRIGGER_STRUCTURAL)
    return compact(converted), manual


def effect_keys(effect_summary: str) -> set[str]:
    return set(EFFECT_KEY_RE.findall(effect_summary or ""))


def systems_for(row: dict[str, str], effects: set[str]) -> list[str]:
    text = " ".join(row.get(key, "") for key in ("trigger_summary", "effect_summary", "dispatch"))
    systems = set(EFFECT_SYSTEMS[key] for key in effects if key in EFFECT_SYSTEMS)
    if any(token in text for token in ("owns", "province", "capital_scope", "is_core", "add_core", "cede_")):
        systems.add("ProvinceState")
    if any(token in text for token in ("stability", "unrest", "disaster")):
        systems.add("StabilityService")
    if any(token in text for token in ("war", "truce", "revolution")):
        systems.add("WarService")
    if any(token in text for token in ("trade", "merchant")):
        systems.add("TradeService")
    if any(token in text for token in ("subject", "vassal", "alliance", "opinion")):
        systems.add("AllianceService")
    if any(token in text for token in ("flag", "modifier", "variable", "dispatch")):
        systems.add("GameStateModule")
    systems.add("PopupService")
    return sorted(systems)


def condition_contract(trigger: str, mapped: str, manual: list[str]) -> str:
    if not trigger:
        return "Sem condição EU4 registrada; o servidor deve definir a elegibilidade."
    suffix = ""
    if manual:
        suffix = " Revisar manualmente: " + ", ".join(manual) + "."
    return "Avaliar no servidor, mantendo AND/OR/NOT e os escopos do texto convertido: " + mapped + "." + suffix


def effect_contract(effect_summary: str, effects: set[str], manual_effects: list[str]) -> str:
    if not effect_summary:
        return "Sem efeito EU4 resumido; implementar o efeito da opção antes de habilitar."
    labels = ", ".join(sorted(effects)) if effects else "efeitos EU4 não identificados"
    suffix = " Revisar manualmente: " + ", ".join(manual_effects) + "." if manual_effects else ""
    return f"Aplicar no servidor através dos sistemas responsáveis ({labels}).{suffix}"


def probability_fields(row: dict[str, str], source_base: str, modifiers: list[dict[str, str]]) -> dict[str, str]:
    days = parse_days(row.get("base_mtth_days", ""), source_base or row.get("base_mtth", ""))
    triggered = row.get("triggered_only") == "sim"
    fire_once = row.get("fire_only_once") == "sim"
    if triggered:
        mode = "triggered_pool_or_chain"
        rule = "Não rolar sozinho: disparar somente pelo on_action/random_pool/scripted_call indicado no dispatch, após validar as condições."
    elif days is None:
        mode = "manual_trigger"
        rule = "Sem MTTH autónomo detectado; disparar somente quando o sistema do jogo chamar o evento."
    else:
        mode = "monthly_mtth_one_time" if fire_once else "monthly_mtth_recurring"
        monthly = 1 - math.exp(-30.0 / days) if days > 0 else 1.0
        annual = 1 - math.exp(-365.25 / days) if days > 0 else 1.0
        flag_note = " Marcar EventFlags para impedir repetição depois da escolha." if fire_once else ""
        rule = (
            "A cada virada de mês, se elegível, rolar a chance base equivalente ao MTTH; "
            "aplicar os fatores dos modificadores ativos antes da rolagem."
            + flag_note
        )
        return {
            "activation_mode": mode,
            "base_mtth_days_roblox": f"{days:.4f}".rstrip("0").rstrip("."),
            "base_mtth_months_roblox": f"{days / 30.0:.4f}".rstrip("0").rstrip("."),
            "base_chance_per_month_percent": percent(monthly),
            "base_chance_per_year_percent": percent(annual),
            "probability_rule": rule,
            "modifier_formula": "effective_mtth_days = base_mtth_days × product(factor dos modificadores cujas condições forem verdadeiras)",
        }
    return {
        "activation_mode": mode,
        "base_mtth_days_roblox": f"{days:.4f}".rstrip("0").rstrip(".") if days is not None else "",
        "base_mtth_months_roblox": f"{days / 30.0:.4f}".rstrip("0").rstrip(".") if days is not None else "",
        "base_chance_per_month_percent": "",
        "base_chance_per_year_percent": "",
        "probability_rule": rule,
        "modifier_formula": "Os fatores só entram quando o evento for chamado; não há chance autónoma enquanto triggered_only estiver ativo.",
    }


def serialize_modifiers(modifiers: list[dict[str, str]], fallback_count: str) -> str:
    if not modifiers:
        return "" if not fallback_count or fallback_count == "0" else f"{fallback_count} modificadores não extraídos do arquivo-fonte"
    return " | ".join(f"factor={item['factor']} quando {item['condition']}" for item in modifiers)


def build_row(row: dict[str, str], tags: set[str], events_root: Path) -> tuple[dict[str, str], set[str]]:
    refs = fixed_country_refs(row, tags)
    block = find_event_block(events_root, row.get("source_file", ""), row.get("event_id", ""))
    source_base, modifiers = extract_mtth_rules(block)
    mapped, manual_triggers = mapped_trigger(row.get("trigger_summary", ""))
    effect_set = effect_keys(row.get("effect_summary", ""))
    manual_effects = sorted(effect_set - set(EFFECT_SYSTEMS))
    probability = probability_fields(row, source_base, modifiers)
    systems = systems_for(row, effect_set)
    status = "automatic_candidate" if not manual_triggers and not manual_effects else "requires_manual_mapping"
    title = row.get("title_en") or row.get("title_key") or row.get("event_id", "")
    description = row.get("desc_en") or row.get("desc_key") or ""
    options = row.get("option_text_en") or row.get("option_keys") or ""
    once_guard = f'EventFlags["eu4_{row.get("event_id", "")}"]' if row.get("fire_only_once") == "sim" else "não necessário"
    output = dict(row)
    output.update(
        {
            "roblox_event_key": f"eu4_{row.get('event_id', '')}",
            "roblox_title": title,
            "roblox_description": description,
            "roblox_options": options,
            "eligibility_scope": "all_countries_without_fixed_tag",
            "country_filter_removed": "sim",
            "fixed_country_refs": "",
            "roblox_trigger": condition_contract(row.get("trigger_summary", ""), mapped, manual_triggers),
            "roblox_trigger_converted": mapped,
            "roblox_manual_rules": ", ".join(manual_triggers),
            "roblox_effect": effect_contract(row.get("effect_summary", ""), effect_set, manual_effects),
            "roblox_effect_keys": ", ".join(sorted(effect_set)),
            "roblox_manual_effects": ", ".join(manual_effects),
            "roblox_systems": ", ".join(systems),
            "source_mtth": source_base or row.get("base_mtth", ""),
            "mtth_modifier_rules": serialize_modifiers(modifiers, row.get("mtth_modifiers", "")),
            "event_once_guard": once_guard,
            "event_pool": "GeneralTriggered" if row.get("triggered_only") == "sim" else "GeneralMonthly",
            "roblox_ui": "Popup modal central: título, descrição, opções; uma escolha; efeitos aplicados no servidor; fechar somente após a escolha.",
            "conversion_status": status,
            "implementation_status": "catalog_ready_manual_review" if status != "automatic_candidate" else "catalog_ready",
        }
    )
    output.update(probability)
    return output, refs


def write_csv(path: Path, rows: Iterable[dict[str, str]], fieldnames: list[str]) -> None:
    path.parent.mkdir(parents=True, exist_ok=True)
    with path.open("w", encoding="utf-8-sig", newline="") as handle:
        writer = csv.DictWriter(handle, fieldnames=fieldnames, extrasaction="ignore")
        writer.writeheader()
        writer.writerows(rows)


def main() -> None:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--input", type=Path, default=Path("eventos_eu4/eventos_popup_visiveis.csv"))
    parser.add_argument("--eu4-root", type=Path, required=True)
    parser.add_argument("--output", type=Path, default=Path("eventos_eu4"))
    args = parser.parse_args()

    with args.input.open(encoding="utf-8-sig", newline="") as handle:
        source_rows = list(csv.DictReader(handle))
    if not source_rows:
        raise SystemExit("O catálogo de entrada está vazio.")

    tags = read_country_tags(args.eu4_root)
    events_root = args.eu4_root / "events"
    candidates = [
        row
        for row in source_rows
        if row.get("scope") == "geral"
        and row.get("popup_candidate") == "sim"
        and row.get("screen_visibility") == "popup_visivel"
        and row.get("hidden") != "sim"
    ]

    included: list[dict[str, str]] = []
    excluded: list[dict[str, str]] = []
    for row in candidates:
        converted, refs = build_row(row, tags, events_root)
        if refs:
            excluded_row = dict(row)
            excluded_row.update(
                {
                    "fixed_country_refs": ", ".join(sorted(refs)),
                    "exclusion_reason": "referencia_pais_fixo_no_trigger_efeito_dispatch_ou_opcao",
                    "review_note": "Manter em um catálogo específico ou criar uma regra explícita de país antes de usar.",
                }
            )
            excluded.append(excluded_row)
        else:
            included.append(converted)

    input_fields = list(source_rows[0].keys())
    additions = [
        "roblox_event_key",
        "roblox_title",
        "roblox_description",
        "roblox_options",
        "eligibility_scope",
        "country_filter_removed",
        "fixed_country_refs",
        "roblox_trigger",
        "roblox_trigger_converted",
        "roblox_manual_rules",
        "roblox_effect",
        "roblox_effect_keys",
        "roblox_manual_effects",
        "roblox_systems",
        "source_mtth",
        "mtth_modifier_rules",
        "activation_mode",
        "base_mtth_days_roblox",
        "base_mtth_months_roblox",
        "base_chance_per_month_percent",
        "base_chance_per_year_percent",
        "probability_rule",
        "modifier_formula",
        "event_once_guard",
        "event_pool",
        "roblox_ui",
        "conversion_status",
        "implementation_status",
    ]
    fieldnames = input_fields + [field for field in additions if field not in input_fields]
    excluded_fields = input_fields + ["fixed_country_refs", "exclusion_reason", "review_note"]

    included.sort(key=lambda row: (row.get("event_id", ""), row.get("source_file", "")))
    excluded.sort(key=lambda row: (row.get("event_id", ""), row.get("source_file", "")))
    write_csv(args.output / "eventos_popup_gerais_roblox.csv", included, fieldnames)
    write_csv(args.output / "eventos_popup_gerais_excluidos.csv", excluded, excluded_fields)

    json_rows = []
    for row in included:
        json_rows.append(
            {
                "eventKey": row["roblox_event_key"],
                "sourceEventId": row["event_id"],
                "title": row["roblox_title"],
                "description": row["roblox_description"],
                "options": [item.strip() for item in row["roblox_options"].split(";") if item.strip()],
                "scope": row["eligibility_scope"],
                "trigger": row["roblox_trigger_converted"],
                "manualRules": [item.strip() for item in row["roblox_manual_rules"].split(",") if item.strip()],
                "effectSummary": row["effect_summary"],
                "effectKeys": [item.strip() for item in row["roblox_effect_keys"].split(",") if item.strip()],
                "systems": [item.strip() for item in row["roblox_systems"].split(",") if item.strip()],
                "activationMode": row["activation_mode"],
                "baseMtthDays": float(row["base_mtth_days_roblox"]) if row["base_mtth_days_roblox"] else None,
                "baseChancePerMonthPercent": float(row["base_chance_per_month_percent"]) if row["base_chance_per_month_percent"] else None,
                "baseChancePerYearPercent": float(row["base_chance_per_year_percent"]) if row["base_chance_per_year_percent"] else None,
                "mtthModifierRules": row["mtth_modifier_rules"],
                "fireOnlyOnce": row["fire_only_once"] == "sim",
                "onceGuard": row["event_once_guard"],
                "dispatch": row["dispatch"],
                "conversionStatus": row["conversion_status"],
            }
        )
    (args.output / "eventos_popup_gerais_roblox.json").write_text(
        json.dumps(json_rows, ensure_ascii=False, indent=2), encoding="utf-8"
    )

    readme = args.output / "eventos_popup_gerais_roblox.md"
    readme.write_text(
        "\n".join(
            [
                "# Pop-ups gerais para Roblox",
                "",
                f"Catálogo gerado a partir de `{args.input.as_posix()}`.",
                "",
                f"- Candidatos gerais visíveis analisados: **{len(candidates)}**",
                f"- Entraram no pool universal: **{len(included)}**",
                f"- Separados por referência fixa de país: **{len(excluded)}**",
                "",
                "## Regra de país",
                "",
                "Os eventos do CSV principal não possuem tag de país fixa no trigger, efeito, dispatch ou opções. Isso significa que qualquer país pode ser avaliado. As condições históricas continuam valendo: um país só recebe o popup quando cumprir as condições convertidas.",
                "",
                "## Probabilidade",
                "",
                "Quando há MTTH e o evento não é `triggered_only`, a chance base é calculada como risco equivalente por virada de mês: `1 - exp(-30 / MTTH_em_dias)`. A chance anual usa 365,25 dias. Os modificadores do EU4 foram extraídos do arquivo-fonte e devem multiplicar o MTTH quando suas condições forem verdadeiras; fator menor que 1 aumenta a chance e fator maior que 1 diminui.",
                "",
                "Eventos `triggered_only` não têm porcentagem autónoma: entram no pool `GeneralTriggered` e só podem abrir quando o dispatch/on_action/random pool/scripted call os chamar.",
                "",
                "## Uso no jogo",
                "",
                "O JSON é o formato recomendado para um loader no Roblox. O servidor deve ouvir a virada de mês, filtrar `scope`, avaliar `trigger`, calcular MTTH, escolher uma opção e aplicar o efeito antes de enviar o modal ao cliente. Linhas com `conversion_status=requires_manual_mapping` continuam no catálogo, mas precisam de adapter para as regras que o Roblox ainda não possui.",
                "",
                "Os textos permanecem no idioma original localizado do EU4; a conversão não inventa tradução.",
            ]
        )
        + "\n",
        encoding="utf-8",
    )

    print(f"input_rows={len(source_rows)}")
    print(f"country_tags={len(tags)}")
    print(f"popup_general_candidates={len(candidates)}")
    print(f"universal_rows={len(included)}")
    print(f"excluded_fixed_country_rows={len(excluded)}")
    print(f"automatic_candidates={sum(row['conversion_status'] == 'automatic_candidate' for row in included)}")
    print(f"manual_mapping_rows={sum(row['conversion_status'] != 'automatic_candidate' for row in included)}")
    print(f"output_csv={args.output / 'eventos_popup_gerais_roblox.csv'}")
    print(f"output_json={args.output / 'eventos_popup_gerais_roblox.json'}")


if __name__ == "__main__":
    main()
