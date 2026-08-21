"""Create a realistic, implementation-ready popup-event plan for the Roblox game.

This does not modify Roblox Studio.  It creates a small, curated catalog that
uses the project's current country, province, economy, war and navy data, plus
a full triage of the original universal EU4 popup catalog for future phases.
"""

from __future__ import annotations

import argparse
import csv
import json
from collections import Counter
from pathlib import Path
from typing import Any


CORE = [
    "EventState (flags, cooldowns, modifiers e histórico)",
    "EventService no servidor",
    "PopupRemote + validação de escolha no servidor",
]

POOL_CONFIG = {
    "monthly_economy": {
        "check_every_months": 1,
        "no_event_weight": 6000,
        "purpose": "economia, comércio e obras; baixa frequência para não inundar o jogador",
    },
    "monthly_society": {
        "check_every_months": 1,
        "no_event_weight": 6500,
        "purpose": "províncias, cultura, religião e estabilidade",
    },
    "monthly_war": {
        "check_every_months": 1,
        "no_event_weight": 7000,
        "purpose": "situações militares; só entra no sorteio quando há contexto de guerra ou marinha",
    },
    "quarterly_diplomacy": {
        "check_every_months": 3,
        "no_event_weight": 3200,
        "purpose": "relações com vizinhos, comércio externo e fronteiras",
    },
    "four_year_court": {
        "check_every_months": 48,
        "no_event_weight": 850,
        "purpose": "eventos memoráveis de corte e administração inspirados no pulse de quatro anos do EU4",
    },
}


def metric(key: str, op: str, value: Any) -> dict[str, Any]:
    return {"kind": "metric", "key": key, "op": op, "value": value}


def province_any(*rules: dict[str, Any]) -> dict[str, Any]:
    return {"kind": "province_any", "all": list(rules)}


def no_flag(key: str) -> dict[str, Any]:
    return {"kind": "flag_absent", "key": key}


def delta(stat: str, value: float, unit: str = "flat") -> dict[str, Any]:
    return {"op": "change_stat", "stat": stat, "value": value, "unit": unit}


def timed_modifier(key: str, months: int, stat: str, value: float) -> dict[str, Any]:
    scope = "province" if stat.startswith("province.") else "nation"
    result: dict[str, Any] = {
        "op": "add_timed_modifier",
        "key": key,
        "months": months,
        "scope": scope,
        "changes": [{"stat": stat, "value": value}],
    }
    if scope == "province":
        result["selector"] = "eligible_province"
    return result


def province_change(stat: str, value: float, selector: str = "eligible_province") -> dict[str, Any]:
    return {"op": "change_province_stat", "selector": selector, "stat": stat, "value": value}


def set_flag(key: str, months: int | None = None) -> dict[str, Any]:
    value: dict[str, Any] = {"op": "set_flag", "key": key}
    if months is not None:
        value["expires_after_months"] = months
    return value


def choice(key: str, label: str, ai_weight: int, *effects: dict[str, Any]) -> dict[str, Any]:
    return {"id": key, "label_pt": label, "ai_weight": ai_weight, "effects": list(effects)}


def event(
    event_id: str,
    title: str,
    description: str,
    category: str,
    source_id: str,
    source_title: str,
    pool: str,
    weight: int,
    cooldown: int,
    eligibility: list[dict[str, Any]],
    target: str,
    choices: list[dict[str, Any]],
    adapters: list[str] | None = None,
    readiness: str = "ready_after_event_core",
    priority: int = 2,
) -> dict[str, Any]:
    return {
        "id": event_id,
        "title_pt": title,
        "description_pt": description,
        "category": category,
        "priority": priority,
        "scope": "all_countries_without_fixed_tag",
        "source_eu4": {"event_id": source_id, "title": source_title},
        "activation": {
            "kind": "weighted_pulse",
            "pool": pool,
            "weight": weight,
            "event_cooldown_months": cooldown,
            "global_popup_cooldown_months": 18,
            "chance_formula": "weight / (pool.no_event_weight + soma dos pesos elegíveis)",
        },
        "eligibility": {"all": eligibility},
        "target": target,
        "choices": choices,
        "audience": "human_popup_ai_auto_choice",
        "runtime_dependencies": CORE + (adapters or []),
        "readiness": readiness,
    }


def build_events() -> list[dict[str, Any]]:
    return [
        event(
            "economy.gift_to_state",
            "Contribuição ao Estado",
            "Uma família influente oferece recursos ao governo em troca de reconhecimento público.",
            "economy", "5008", "Gift to the State", "monthly_economy", 32, 72,
            [metric("country.stability", ">=", 0), metric("nation.totalIncome", ">=", 4)], "nation",
            [
                choice("treasury", "Registrar a contribuição no tesouro", 55, delta("country.cash", 0.35, "months_of_income")),
                choice("honors", "Financiar honras públicas", 45, delta("country.cash", 0.12, "months_of_income"), delta("country.prestige", 4)),
            ],
        ),
        event(
            "economy.debt_restructuring",
            "Debate sobre a Dívida",
            "Os credores exigem uma resposta antes que a falta de caixa prejudique a administração.",
            "economy", "5068", "Sale of Offices", "monthly_economy", 42, 48,
            [metric("loans.count", ">=", 1), metric("nation.cashMonthsOfIncome", "<=", 1.0)], "nation",
            [
                choice("sell_offices", "Vender cargos administrativos", 50, delta("country.cash", 0.55, "months_of_income"), timed_modifier("reduced_tax_collection", 60, "nation.taxIncomeMultiplier", -0.10), delta("country.prestige", -3)),
                choice("austerity", "Cortar gastos por alguns anos", 50, timed_modifier("austerity", 36, "nation.maintenanceMultiplier", -0.12), delta("country.stability", -1)),
            ],
            ["Loan adapter (Data.Info.LoansPayingOff)", "Cash-to-income metric"],
        ),
        event(
            "economy.market_boom",
            "Temporada de Mercado Favorável",
            "Rotas comerciais movimentadas criam uma oportunidade curta para ampliar os ganhos do país.",
            "trade", "5019", "Exceptional Year", "monthly_economy", 28, 84,
            [metric("nation.portCount", ">=", 1), metric("nation.tradeIncome", ">=", 5), metric("war.atWar", "=", False)], "nation",
            [
                choice("reinvest", "Reinvestir nos portos", 55, delta("country.cash", -0.15, "months_of_income"), timed_modifier("market_investment", 48, "nation.tradeIncomeMultiplier", 0.12)),
                choice("reserve", "Guardar o lucro", 45, delta("country.cash", 0.28, "months_of_income")),
            ],
            ["NationEconomyBook port/trade adapter"],
        ),
        event(
            "economy.foreign_competition",
            "Concorrência Comercial Estrangeira",
            "Mercadores de fora passaram a disputar espaço nas rotas que sustentam nossa renda.",
            "trade", "5092", "Foreign Trade Competition Rises", "monthly_economy", 30, 72,
            [metric("nation.portCount", ">=", 1), metric("nation.tradeIncome", ">=", 7)], "nation",
            [
                choice("protect", "Cobrar tarifas protetoras", 45, timed_modifier("protective_tariffs", 36, "nation.tradeIncomeMultiplier", 0.08), delta("country.unrest", 3)),
                choice("compete", "Apoiar nossos mercadores", 55, delta("country.cash", -0.20, "months_of_income"), timed_modifier("merchant_competition", 48, "nation.tradeIncomeMultiplier", 0.14)),
            ],
        ),
        event(
            "economy.monopoly_charter",
            "Carta para Companhia Mercantil",
            "Um grupo de comerciantes pede privilégios para organizar uma companhia de comércio.",
            "trade", "5070", "Monopoly Company Formed", "monthly_economy", 24, 96,
            [metric("nation.portCount", ">=", 1), metric("nation.provinceCount", ">=", 6), metric("war.atWar", "=", False)], "nation",
            [
                choice("charter", "Conceder a carta", 60, timed_modifier("merchant_company", 60, "nation.tradeIncomeMultiplier", 0.15), delta("country.prestige", -2)),
                choice("open_market", "Manter o mercado aberto", 40, delta("country.prestige", 3), delta("country.cash", 0.10, "months_of_income")),
            ],
        ),
        event(
            "economy.debased_currency",
            "Moeda Desvalorizada",
            "A escassez de caixa leva funcionários a sugerir uma redução discreta no valor da moeda.",
            "economy", "5055", "Corruption", "monthly_economy", 35, 60,
            [metric("nation.cashMonthsOfIncome", "<=", 0.25), metric("loans.count", ">=", 1)], "nation",
            [
                choice("debase", "Aceitar a desvalorização", 45, delta("country.cash", 0.30, "months_of_income"), timed_modifier("currency_distrust", 48, "nation.taxIncomeMultiplier", -0.08), delta("country.unrest", 4)),
                choice("refuse", "Recusar e preservar a confiança", 55, delta("country.stability", -1), delta("country.prestige", 2)),
            ],
            ["Cash-to-income metric"],
        ),
        event(
            "economy.agricultural_reform",
            "Reforma Agrícola Local",
            "Produtores de uma província propõem novas técnicas para aumentar a colheita.",
            "province", "5037", "Agricultural Revolution", "monthly_economy", 22, 96,
            [province_any(metric("province.development", ">=", 8), metric("province.isCapital", "=", False))], "eligible_province",
            [
                choice("fund", "Financiar a experiência", 55, delta("country.cash", -0.25, "months_of_income"), timed_modifier("agricultural_reform", 72, "nation.taxIncomeMultiplier", 0.08)),
                choice("tax", "Cobrar uma parcela da colheita", 45, delta("country.cash", 0.18, "months_of_income"), province_change("province.unrest", 4)),
            ],
            ["ProvinceState selector"],
        ),
        event(
            "economy.public_works",
            "Projeto de Obras Públicas",
            "A prosperidade permite discutir uma obra que trará prestígio e organização ao país.",
            "economy", "5085", "Build a Great Palace", "monthly_economy", 18, 120,
            [metric("nation.totalDevelopment", ">=", 35), metric("nation.cashMonthsOfIncome", ">=", 2), metric("war.atWar", "=", False)], "nation",
            [
                choice("build", "Financiar a obra", 55, delta("country.cash", -0.75, "months_of_income"), delta("country.prestige", 8), timed_modifier("public_works", 60, "nation.unrestModifier", -3)),
                choice("reserve", "Priorizar o tesouro", 45, delta("country.cash", 0.05, "months_of_income"), delta("country.prestige", -2)),
            ],
            ["Cash-to-income metric"],
        ),
        event(
            "economy.harbor_repair",
            "Reparos no Porto",
            "A infraestrutura naval precisa de manutenção antes que o comércio e os navios sofram prejuízos.",
            "army_navy", "5032", "Reformation of the Navy", "monthly_economy", 25, 60,
            [metric("nation.portCount", ">=", 1), metric("country.ships", ">=", 2)], "nation",
            [
                choice("repair", "Pagar pelos reparos", 60, delta("country.cash", -0.20, "months_of_income"), timed_modifier("maintained_harbors", 36, "nation.tradeIncomeMultiplier", 0.08)),
                choice("delay", "Adiar a manutenção", 40, timed_modifier("neglected_harbors", 24, "nation.navalCapacityMultiplier", -0.10)),
            ],
            ["NavyService statistic adapter"],
        ),
        event(
            "society.local_grievances",
            "Queixas Locais",
            "Uma província fora da capital acumula descontentamento e exige atenção do governo.",
            "stability_society", "5005", "Revolt!", "monthly_society", 45, 48,
            [province_any(metric("province.unrest", ">=", 25), metric("province.isCapital", "=", False))], "eligible_province",
            [
                choice("appease", "Negociar concessões", 50, delta("country.cash", -0.20, "months_of_income"), province_change("province.unrest", -14)),
                choice("enforce", "Reforçar a ordem", 50, province_change("province.unrest", 8), timed_modifier("local_crackdown", 24, "nation.unrestModifier", -2)),
            ],
            ["ProvinceState unrest selector"],
        ),
        event(
            "society.cultural_accommodation",
            "Acomodação Cultural",
            "Líderes de uma comunidade local pedem reconhecimento de seus costumes.",
            "religion_culture", "5052", "Unhappiness Among the Peasantry", "monthly_society", 30, 84,
            [province_any(metric("province.cultureAccepted", "=", False), metric("province.isCapital", "=", False))], "eligible_province",
            [
                choice("recognize", "Reconhecer costumes locais", 60, province_change("province.unrest", -12), delta("country.prestige", 3)),
                choice("centralize", "Impor a administração central", 40, province_change("province.unrest", 8), timed_modifier("centralization", 36, "nation.taxIncomeMultiplier", 0.05)),
            ],
            ["Culture acceptance adapter"],
        ),
        event(
            "society.city_charter",
            "Carta Municipal",
            "Uma cidade próspera pede direitos formais para conduzir melhor seus próprios assuntos.",
            "stability_society", "5076", "Cities Demand Old Rights", "monthly_society", 26, 96,
            [province_any(metric("province.development", ">=", 10), metric("province.isCapital", "=", False))], "eligible_province",
            [
                choice("grant", "Conceder a carta", 55, province_change("province.unrest", -10), timed_modifier("municipal_charters", 48, "nation.taxIncomeMultiplier", -0.04)),
                choice("deny", "Recusar o pedido", 45, province_change("province.unrest", 9), delta("country.prestige", -2)),
            ],
            ["ProvinceState selector"],
        ),
        event(
            "society.ordinance_ignored",
            "Ordenanças Ignoradas",
            "Autoridades locais passaram a ignorar regras administrativas fora da capital.",
            "province", "5077", "Non-enforcement of Ordinances", "monthly_society", 24, 72,
            [province_any(metric("province.isCapital", "=", False), metric("province.development", ">=", 6))], "eligible_province",
            [
                choice("inspect", "Enviar inspetores", 55, delta("country.cash", -0.12, "months_of_income"), province_change("province.unrest", -7)),
                choice("tolerate", "Tolerar por enquanto", 45, timed_modifier("weak_ordinances", 24, "nation.taxIncomeMultiplier", -0.05), delta("country.prestige", -1)),
            ],
            ["ProvinceState selector"],
        ),
        event(
            "society.fort_repair",
            "Reparo de Fortificação",
            "Uma fortificação precisa de atenção antes de se tornar um ponto fraco na fronteira.",
            "province", "5057", "Fortification Effort", "monthly_society", 20, 72,
            [province_any(metric("province.hasFort", "=", True), metric("province.isCapital", "=", False))], "eligible_province",
            [
                choice("repair", "Reparar a fortificação", 60, delta("country.cash", -0.25, "months_of_income"), timed_modifier("repaired_fort", 60, "province.defenseMultiplier", 0.15)),
                choice("delay", "Adiar o reparo", 40, province_change("province.unrest", 2)),
            ],
            ["Building parser", "ProvinceState selector"],
        ),
        event(
            "society.great_fire",
            "Incêndio na Capital",
            "Um grande incêndio atinge a capital e obriga o governo a escolher entre custo imediato e recuperação lenta.",
            "province", "random_event.27", "The Great Fire", "monthly_society", 8, 180,
            [metric("nation.totalDevelopment", ">=", 45), metric("war.atWar", "=", False), no_flag("capital_fire_recent")], "capital",
            [
                choice("rebuild", "Financiar a reconstrução", 65, delta("country.cash", -0.50, "months_of_income"), delta("country.prestige", 4), province_change("province.unrest", -8, "capital"), set_flag("capital_fire_recent", 180)),
                choice("contain", "Conter gastos", 35, province_change("province.unrest", 8, "capital"), delta("country.prestige", -4), set_flag("capital_fire_recent", 180)),
            ],
            ["Capital resolver", "Event flags"],
        ),
        event(
            "society.reconstruction_grant",
            "Verba de Reconstrução",
            "Uma área recém-turbulenta pede recursos para recuperar estradas e mercados locais.",
            "stability_society", "5089", "Petition for Redress", "monthly_society", 22, 72,
            [metric("country.unrest", ">=", 15), metric("war.atWar", "=", False)], "eligible_province",
            [
                choice("fund", "Liberar a verba", 55, delta("country.cash", -0.25, "months_of_income"), province_change("province.unrest", -10)),
                choice("refuse", "Recusar a verba", 45, province_change("province.unrest", 7), delta("country.prestige", -2)),
            ],
            ["ProvinceState selector"],
        ),
        event(
            "society.rebel_whispers",
            "Rumores Separatistas",
            "Mensagens de rebeldes circulam por províncias inquietas e podem se transformar em uma crise maior.",
            "stability_society", "5005", "Revolt!", "monthly_society", 38, 60,
            [metric("country.unrest", ">=", 35), metric("country.overextension", ">=", 10)], "eligible_province",
            [
                choice("reform", "Reduzir as tensões", 55, delta("country.cash", -0.18, "months_of_income"), timed_modifier("separatist_relief", 36, "nation.unrestModifier", -5)),
                choice("crackdown", "Prender os agitadores", 45, province_change("province.unrest", 10), delta("country.prestige", -2)),
            ],
            ["Overextension adapter", "ProvinceState selector"],
        ),
        event(
            "war.supply_crisis",
            "Crise de Suprimentos",
            "A guerra está pressionando homens, caixa e logística ao mesmo tempo.",
            "war", "random_event.11", "Foreign Military Expert", "monthly_war", 48, 48,
            [metric("war.atWar", "=", True), metric("country.warExhaustion", ">=", 5), metric("nation.manpowerRatio", "<=", 0.40)], "nation",
            [
                choice("requisition", "Requisitar recursos locais", 45, delta("country.cash", 0.18, "months_of_income"), delta("country.unrest", 6), timed_modifier("emergency_supply", 18, "nation.armyMaintenanceMultiplier", -0.10)),
                choice("shorten_lines", "Encurtar linhas de suprimento", 55, timed_modifier("shortened_supply_lines", 24, "nation.armyMaintenanceMultiplier", -0.12), delta("country.prestige", -2)),
            ],
            ["WarService adapter", "Manpower ratio metric"],
        ),
        event(
            "war.veteran_officer",
            "Oficial Veterano",
            "Um comandante experiente oferece instrução para as tropas durante a guerra.",
            "army_navy", "5027", "Reformation of the Army", "monthly_war", 25, 72,
            [metric("war.atWar", "=", True), metric("country.manpower", ">=", 1000)], "nation",
            [
                choice("hire", "Contratar o oficial", 60, delta("country.cash", -0.30, "months_of_income"), timed_modifier("veteran_drill", 36, "nation.armyCombatMultiplier", 0.08)),
                choice("decline", "Agradecer e recusar", 40, delta("country.prestige", -1)),
            ],
            ["ArmyService stat adapter"],
        ),
        event(
            "war.blockade_gaps",
            "Falhas no Bloqueio",
            "Relatórios navais indicam brechas que permitem passagem de suprimentos inimigos.",
            "army_navy", "random_event.16", "Gaps in the Blockade", "monthly_war", 22, 60,
            [metric("war.atWar", "=", True), metric("nation.portCount", ">=", 1), metric("country.ships", ">=", 3)], "nation",
            [
                choice("patrol", "Enviar patrulhas", 60, delta("country.cash", -0.18, "months_of_income"), timed_modifier("tight_blockade", 24, "nation.navalInterdictionMultiplier", 0.12)),
                choice("redirect", "Redirecionar navios para escolta", 40, timed_modifier("convoy_escort", 24, "nation.tradeIncomeMultiplier", -0.06)),
            ],
            ["NavyService war-context adapter"],
        ),
        event(
            "war.land_sea_budget",
            "Exército ou Marinha?",
            "O investimento naval cresce, mas comandantes terrestres alertam que o exército pode ficar para trás.",
            "army_navy", "6001", "Land Traditions Scorned", "four_year_court", 100, 120,
            [metric("nation.portCount", ">=", 1), metric("country.ships", ">=", 2), metric("country.manpower", ">=", 1500)], "nation",
            [
                choice("navy", "Priorizar a marinha", 50, timed_modifier("naval_priority", 48, "nation.navalCapacityMultiplier", 0.10), timed_modifier("army_budget_cut", 48, "nation.armyMaintenanceMultiplier", 0.05)),
                choice("army", "Reforçar o exército", 50, timed_modifier("army_priority", 48, "nation.armyCombatMultiplier", 0.06), delta("country.prestige", 2)),
            ],
            ["ArmyService stat adapter", "NavyService statistic adapter"],
        ),
        event(
            "war.flagship_project",
            "Projeto de Nau-Capitânia",
            "Os estaleiros propõem uma embarcação de destaque para elevar o prestígio naval do país.",
            "army_navy", "random_event.7", "A New Flagship!", "monthly_war", 16, 120,
            [metric("nation.portCount", ">=", 1), metric("country.ships", ">=", 4), metric("nation.cashMonthsOfIncome", ">=", 1.5)], "nation",
            [
                choice("commission", "Comissionar a nau", 55, delta("country.cash", -0.65, "months_of_income"), delta("country.prestige", 7), timed_modifier("flagship_program", 60, "nation.navalCapacityMultiplier", 0.08)),
                choice("merchant_fleet", "Investir em navios mercantes", 45, delta("country.cash", -0.30, "months_of_income"), timed_modifier("merchant_fleet", 48, "nation.tradeIncomeMultiplier", 0.10)),
            ],
            ["NavyService statistic adapter", "Cash-to-income metric"],
        ),
        event(
            "war.frontier_garrison",
            "Guarnição de Fronteira",
            "Uma fortificação em região distante pede reforços para manter a segurança local.",
            "army_navy", "5074", "Establish Cantonments", "monthly_war", 20, 84,
            [province_any(metric("province.hasFort", "=", True), metric("province.isCapital", "=", False)), metric("country.manpower", ">=", 1200)], "eligible_province",
            [
                choice("reinforce", "Enviar guarnição", 60, delta("country.manpower", -250), timed_modifier("frontier_garrison", 48, "province.defenseMultiplier", 0.12)),
                choice("defer", "Adiar o reforço", 40, province_change("province.unrest", 4)),
            ],
            ["ArmyService stat adapter", "ProvinceState selector"],
        ),
        event(
            "diplomacy.boundary_dispute",
            "Disputa de Fronteira",
            "Cartógrafos apontam uma província vizinha cuja fronteira e direito histórico são contestados.",
            "diplomacy", "5087", "Boundary Dispute", "quarterly_diplomacy", 40, 96,
            [metric("war.atWar", "=", False), metric("diplomacy.hasEligibleBorderClaim", "=", True)], "eligible_border_province",
            [
                choice("claim", "Formalizar a reivindicação", 55, {"op": "add_claim", "selector": "eligible_border_province"}, delta("country.prestige", 2)),
                choice("deescalate", "Evitar escalada", 45, {"op": "change_opinion", "target": "border_owner", "value": 15}, delta("country.prestige", -1)),
            ],
            ["ProvinceState cores/claims adapter", "Border adjacency adapter"],
        ),
        event(
            "diplomacy.trade_envoy",
            "Enviado Comercial",
            "Um vizinho envia representantes para discutir regras de comércio e acesso aos mercados.",
            "diplomacy", "5025", "Excellent Diplomacy", "quarterly_diplomacy", 34, 72,
            [metric("war.atWar", "=", False), metric("nation.tradeIncome", ">=", 5), metric("diplomacy.hasPeacefulNeighbor", "=", True)], "neighbor_country",
            [
                choice("treaty", "Firmar acordo comercial", 60, {"op": "change_opinion", "target": "neighbor_country", "value": 12}, timed_modifier("trade_envoy", 36, "nation.tradeIncomeMultiplier", 0.07)),
                choice("decline", "Recusar educadamente", 40, delta("country.prestige", 1)),
            ],
            ["AllianceService opinion adapter", "Border adjacency adapter"],
        ),
        event(
            "diplomacy.insulted_envoy",
            "Enviado Ofendido",
            "Um representante nosso foi tratado com desprezo por uma corte vizinha.",
            "diplomacy", "5056", "Diplomatic Insult", "quarterly_diplomacy", 26, 60,
            [metric("war.atWar", "=", False), metric("diplomacy.hasPeacefulNeighbor", "=", True)], "neighbor_country",
            [
                choice("protest", "Enviar protesto formal", 45, {"op": "change_opinion", "target": "neighbor_country", "value": -20}, delta("country.prestige", 2)),
                choice("ignore", "Ignorar a ofensa", 55, {"op": "change_opinion", "target": "neighbor_country", "value": 4}, delta("country.prestige", -1)),
            ],
            ["AllianceService opinion adapter", "Border adjacency adapter"],
        ),
        event(
            "diplomacy.dissidents_abroad",
            "Dissidentes no Exterior",
            "Grupos fora das fronteiras buscam apoio discreto para pressionar um governo vizinho.",
            "diplomacy", "5091", "Support for Dissidents Abroad", "quarterly_diplomacy", 18, 96,
            [metric("war.atWar", "=", False), metric("diplomacy.hasNonAlliedNeighbor", "=", True), metric("nation.cashMonthsOfIncome", ">=", 1)], "neighbor_country",
            [
                choice("support", "Apoiar discretamente", 35, delta("country.cash", -0.20, "months_of_income"), {"op": "change_opinion", "target": "neighbor_country", "value": -15}),
                choice("stay_out", "Não interferir", 65, delta("country.prestige", 1)),
            ],
            ["AllianceService opinion adapter", "Border adjacency adapter"],
        ),
        event(
            "diplomacy.embargo_dispute",
            "Impasse de Embargo",
            "Restrições comerciais estrangeiras estão reduzindo a margem dos nossos mercadores.",
            "diplomacy", "5072", "Grant Export Licenses", "quarterly_diplomacy", 24, 72,
            [metric("diplomacy.isEmbargoed", "=", True), metric("nation.tradeIncome", ">=", 4)], "embargoing_country",
            [
                choice("negotiate", "Buscar negociação", 60, delta("country.cash", -0.10, "months_of_income"), {"op": "change_opinion", "target": "embargoing_country", "value": 10}),
                choice("retaliate", "Retaliar comercialmente", 40, {"op": "set_trade_embargo", "target": "embargoing_country", "value": True}, delta("country.prestige", 2)),
            ],
            ["TradeEmbargoBook adapter", "AllianceService opinion adapter"],
        ),
        event(
            "faith.religious_patronage",
            "Patrocínio Religioso",
            "Líderes religiosos pedem apoio para uma obra que fortaleça a coesão da fé nacional.",
            "religion_culture", "6004", "Vatican Infiltration", "monthly_society", 20, 84,
            [metric("country.religionKnown", "=", True), metric("war.atWar", "=", False), metric("country.stability", "<=", 2)], "nation",
            [
                choice("fund", "Apoiar a obra", 60, delta("country.cash", -0.20, "months_of_income"), delta("country.stability", 1), delta("country.prestige", 2)),
                choice("decline", "Recusar o gasto", 40, delta("country.prestige", -2)),
            ],
            ["Country religion adapter"],
        ),
        event(
            "faith.missionary_setback",
            "Revés Missionário",
            "A conversão religiosa em uma província enfrenta doença, resistência e custos inesperados.",
            "religion_culture", "5050", "Unhappiness Among the Clergy", "monthly_society", 28, 48,
            [metric("conversion.activeCount", ">=", 1)], "converting_province",
            [
                choice("continue", "Financiar a continuidade", 55, delta("country.cash", -0.18, "months_of_income"), timed_modifier("missionary_support", 18, "conversion.speedMultiplier", 0.15)),
                choice("pause", "Suspender por enquanto", 45, {"op": "pause_conversion", "selector": "converting_province", "months": 12}, delta("country.prestige", -1)),
            ],
            ["ProvinceState religion-conversion adapter"],
        ),
        event(
            "culture.public_festival",
            "Festival das Comunidades",
            "Uma celebração local pode aproximar culturas aceitas e diminuir atritos internos.",
            "religion_culture", "5001", "Christian Influences", "monthly_society", 18, 96,
            [metric("culture.acceptedCount", ">=", 1), metric("country.stability", ">=", 0)], "nation",
            [
                choice("sponsor", "Patrocinar o festival", 60, delta("country.cash", -0.14, "months_of_income"), timed_modifier("cultural_festival", 24, "nation.unrestModifier", -3), delta("country.prestige", 2)),
                choice("decline", "Não financiar", 40, delta("country.cash", 0.02, "months_of_income")),
            ],
            ["Culture acceptance adapter"],
        ),
        event(
            "culture.colonial_identity",
            "Identidade Colonial Emergente",
            "Comunidades distantes começam a desenvolver uma identidade própria, diferente da metrópole.",
            "religion_culture", "random_event.2", "Emergent Culture in the Colonies", "four_year_court", 70, 180,
            [metric("colonies.count", ">=", 1), metric("country.stability", ">=", 0), no_flag("colonial_identity_recent")], "colonial_province",
            [
                choice("integrate", "Reconhecer os costumes locais", 60, province_change("province.unrest", -10, "colonial_province"), delta("country.prestige", 3), set_flag("colonial_identity_recent", 180)),
                choice("centralize", "Reafirmar os costumes da metrópole", 40, province_change("province.unrest", 8, "colonial_province"), set_flag("colonial_identity_recent", 180)),
            ],
            ["ColonialProvinces adapter", "Event flags", "ProvinceState selector"],
        ),
        event(
            "culture.court_painter",
            "Pintor da Corte",
            "Um artista talentoso oferece seus serviços para registrar a glória e a memória do país.",
            "religion_culture", "6012", "Court Painter Available", "four_year_court", 100, 120,
            [metric("war.atWar", "=", False), metric("nation.cashMonthsOfIncome", ">=", 0.5), metric("country.stability", "<=", 2)], "nation",
            [
                choice("hire", "Contratar o artista", 65, delta("country.cash", -0.25, "months_of_income"), delta("country.prestige", 10), delta("country.stability", 1)),
                choice("decline", "Recusar o serviço", 35, delta("country.prestige", -5)),
            ],
            ["Cash-to-income metric"],
        ),
        event(
            "state.administrative_assembly",
            "Assembleia Administrativa",
            "O crescimento do país aumenta a pressão por instituições administrativas mais representativas.",
            "government", "6003", "National Institutions", "four_year_court", 90, 144,
            [metric("nation.provinceCount", ">=", 10), metric("nation.totalDevelopment", ">=", 50), metric("country.stability", ">=", 0)], "nation",
            [
                choice("reform", "Criar uma assembleia consultiva", 60, delta("country.cash", -0.30, "months_of_income"), timed_modifier("administrative_assembly", 72, "nation.unrestModifier", -3)),
                choice("centralize", "Preservar o controle central", 40, delta("country.prestige", 2), timed_modifier("centralized_administration", 48, "nation.taxIncomeMultiplier", 0.05)),
            ],
            ["NationEconomyBook province-count adapter"],
        ),
        event(
            "state.scientific_patronage",
            "Patrocínio Científico",
            "Estudiosos propõem um projeto capaz de acelerar o avanço técnico do país.",
            "government", "5083", "Italian Engineer Available", "four_year_court", 80, 96,
            [metric("country.technologyPower", ">=", 20), metric("nation.cashMonthsOfIncome", ">=", 0.75), metric("war.atWar", "=", False)], "nation",
            [
                choice("fund", "Financiar os estudiosos", 60, delta("country.cash", -0.35, "months_of_income"), delta("country.technologyPower", 25), delta("country.prestige", 3)),
                choice("decline", "Priorizar outras despesas", 40, delta("country.cash", 0.04, "months_of_income")),
            ],
            ["TechnologyPower adapter", "Cash-to-income metric"],
        ),
    ]


def summarize_condition(condition: dict[str, Any]) -> str:
    if condition["kind"] == "metric":
        value = "sim" if condition["value"] is True else "não" if condition["value"] is False else str(condition["value"])
        return f"{condition['key']} {condition['op']} {value}"
    if condition["kind"] == "flag_absent":
        return f"sem flag {condition['key']}"
    if condition["kind"] == "province_any":
        return "alguma província: " + " e ".join(summarize_condition(rule) for rule in condition["all"])
    return condition["kind"]


def summarize_effect(effect: dict[str, Any]) -> str:
    if effect["op"] == "change_stat":
        unit = " mês(es) de renda" if effect.get("unit") == "months_of_income" else ""
        sign = "+" if effect["value"] >= 0 else ""
        return f"{effect['stat']} {sign}{effect['value']}{unit}"
    if effect["op"] == "add_timed_modifier":
        changes = ", ".join(f"{item['stat']} {item['value']:+g}" for item in effect["changes"])
        return f"modificador {effect['key']} ({effect['months']}m: {changes})"
    if effect["op"] == "change_province_stat":
        return f"província {effect['selector']}: {effect['stat']} {effect['value']:+g}"
    if effect["op"] == "set_flag":
        return f"flag {effect['key']}"
    return effect["op"]


def feature_reason(row: dict[str, str], inspiration_map: dict[str, list[str]]) -> tuple[str, str, str]:
    event_id = row.get("event_id", "")
    if event_id in inspiration_map:
        return (
            "curated_reference",
            "O evento foi usado como inspiração para um popup realista do catálogo planejado.",
            ", ".join(inspiration_map[event_id]),
        )
    trigger = (row.get("trigger_summary", "") + " " + row.get("roblox_manual_rules", "")).lower()
    needs = []
    checks = [
        ("advisor", "conselheiros"),
        ("ruler", "governante/herdeiro"),
        ("government", "formas de governo"),
        ("estate", "estamentos"),
        ("idea", "ideias/instituições"),
        ("hre", "HRE"),
        ("papal", "sistema papal"),
        ("religion", "regras religiosas avançadas"),
        ("colony", "métricas coloniais"),
        ("trade", "métricas comerciais avançadas"),
        ("province", "seletor de província"),
        ("war", "contexto de guerra"),
        ("flag", "flags de eventos"),
        ("modifier", "modificadores temporários"),
    ]
    for token, label in checks:
        if token in trigger and label not in needs:
            needs.append(label)
    if row.get("conversion_status") == "automatic_candidate":
        return ("review_after_event_core", "Tem condições/efeitos estruturados; revisar o balanceamento e conectá-lo aos adapters.", ", ".join(needs) or "EventState")
    return ("requires_gameplay_adapter", "Não entra no primeiro catálogo para não simular sistemas que o jogo ainda não possui.", ", ".join(needs) or "interpretação manual")


def write_csv(path: Path, rows: list[dict[str, Any]], fields: list[str]) -> None:
    path.parent.mkdir(parents=True, exist_ok=True)
    with path.open("w", encoding="utf-8-sig", newline="") as handle:
        writer = csv.DictWriter(handle, fieldnames=fields, extrasaction="ignore")
        writer.writeheader()
        writer.writerows(rows)


def build_readme(event_count: int, triage_counts: Counter[str]) -> str:
    stage_names = {
        "curated_reference": "Já serviu de inspiração para o catálogo inicial",
        "review_after_event_core": "Revisar depois que o núcleo de eventos existir",
        "requires_gameplay_adapter": "Depende de sistema adicional do jogo",
    }
    stage_lines = "".join(
        f"| {stage_names[stage]} | {count} |\n"
        for stage, count in sorted(triage_counts.items())
    )
    return f"""# Plano de ativação de pop-ups — Roblox

Este plano cria eventos novos em português, inspirados em eventos gerais do EU4, mas adaptados ao estado que o jogo já possui. Ele **não altera o Roblox Studio**: é o contrato para implementar o sistema depois.

## Catálogo inicial

- Eventos planejados: **{event_count}**
- Escopo: qualquer país, sem tag fixa de país.
- Jogador humano: recebe um popup e escolhe.
- IA: usa `ai_weight`, sem abrir interface.
- Um país só pode receber um popup a cada **18 meses**, no mínimo.
- Cada evento também tem seu próprio cooldown.

Os pools têm um peso `no_event_weight`; portanto, mesmo cumprindo as condições, um evento não é garantido. A chance real é sempre:

```text
peso do evento / (peso de nenhum evento + soma dos eventos elegíveis)
```

Isso evita chuva de pop-ups e deixa países pequenos/grandes viverem situações diferentes.

## Dados que o jogo já possui

| Regra do catálogo | Fonte planejada no jogo |
|---|---|
| dinheiro, estabilidade, prestígio, mão de obra, navios, comércio, desenvolvimento | `Workspace.Nations.<tag>.Data` |
| províncias, núcleo, cultura, religião, construção, unrest | `ProvinceState` |
| quantidade de províncias e portos | `NationEconomyBook` |
| guerra | `WarService` |
| alianças/opinião | `AllianceService` |
| vassalos/sujeitos | `VassalService` |
| bloqueios e navios | `NavyService` |
| rebeldes | `RebelService` |
| calendário | `Workspace.Main.DateScript.CurrentYear` e `CurrentMonth` |

## Estado novo mínimo do EventService

Para cada país, o servidor manterá em memória e espelhará de forma leve em `Data.EventState`:

```text
EventState
├── Flags       (ex.: capital_fire_recent)
├── Modifiers   (efeito temporário e mês de expiração)
├── Cooldowns   (mês em que cada evento pode voltar)
├── History     (últimos eventos; evita repetição temática)
└── Pending     (um popup aguardando resposta por país)
```

As regras de `has_dlc`, HRE, papa, governante, conselheiro e ideias do EU4 não foram fingidas no catálogo inicial. Elas ficam na triagem para fases futuras.

## Algoritmo de ativação no servidor

1. Ouvir `CurrentMonth.Changed` no servidor e criar um número de mês (`ano * 12 + mês`). Ignorar repetição do mesmo mês.
2. Expirar flags e modificadores; atualizar os adapters de métricas já indexados.
3. Para cada país válido, pular se já houver popup pendente ou cooldown global de 18 meses.
4. Rodar apenas os pools cuja periodicidade venceu: mensal, trimestral ou de quatro anos.
5. Avaliar somente os eventos daquele pool. Usar `NationEconomyBook` e `ProvinceState`; não fazer varredura completa de 3.359 províncias a cada evento.
6. Sortear `nenhum evento` mais os eventos elegíveis pelos pesos.
7. Para humano, criar `Pending` e enviar título, descrição, escolhas e impactos ao cliente. Para IA, escolher por `ai_weight` no servidor.
8. Ao receber uma escolha, validar no servidor: país, evento pendente, opção permitida e prazo. Só então aplicar efeitos e iniciar cooldown.

## Interface e segurança

- Um modal por vez, com duas ou três escolhas e impacto resumido.
- A escolha nunca aplica efeitos no cliente.
- Prazo recomendado: 90 segundos; se expirar, a escolha padrão da IA é aplicada para não travar a partida.
- Todo efeito monetário usa `months_of_income`, não valores fixos; isso mantém o balanceamento para países pequenos e grandes.

## Contrato dos efeitos

| Operação no JSON | Responsável no servidor |
|---|---|
| `change_stat` | altera somente atributos permitidos em `Data`, com limite mínimo/máximo por estatística |
| `add_timed_modifier` e `set_flag` | `EventState`; remove ao chegar no mês de expiração |
| `change_province_stat` | `ProvinceState`, na província escolhida pelo seletor do evento |
| `add_claim` | registro de reivindicação no estado da província |
| `change_opinion` | serviço de diplomacia, somente entre países válidos |
| `set_trade_embargo` | serviço de comércio, com expiração explícita |
| `pause_conversion` | estado de conversão da província; não cancela nem cria província |

Antes de aplicar qualquer operação, o servidor confere o tipo, os limites e o alvo. Assim um Remote do cliente não pode conceder dinheiro, mudar província de outro país ou repetir uma escolha já usada.

## Triagem completa dos pop-ups do EU4

| Situação | Quantidade |
|---|---:|
{stage_lines}

O arquivo `triagem_popup_geral_para_jogo.csv` não é uma lista para colar no jogo. Ele registra o destino de cada popup geral do EU4: se já inspirou o catálogo, se pode ser revisado após o EventService ou se depende de um sistema futuro.
"""


def main() -> None:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--source", type=Path, default=Path("eventos_eu4/eventos_popup_gerais_roblox.csv"))
    parser.add_argument("--output", type=Path, default=Path("eventos_eu4"))
    args = parser.parse_args()

    events = build_events()
    ids = [item["id"] for item in events]
    if len(ids) != len(set(ids)):
        raise SystemExit("Há IDs repetidos no catálogo planejado.")
    for item in events:
        pool = item["activation"]["pool"]
        if pool not in POOL_CONFIG:
            raise SystemExit(f"Pool desconhecido: {pool}")
        if not item["choices"]:
            raise SystemExit(f"Evento sem escolhas: {item['id']}")

    runtime = {
        "schema_version": "1.0",
        "catalog_name": "Pop-ups gerais planejados para o jogo Roblox",
        "scope_policy": "Todos os países podem participar; condições definem elegibilidade, nunca uma tag fixa.",
        "pools": POOL_CONFIG,
        "event_state": {
            "country_path": "Workspace.Nations.<tag>.Data.EventState",
            "global_popup_cooldown_months": 18,
            "max_pending_popups_per_country": 1,
            "human_timeout_seconds": 90,
            "ai_selection": "weighted_by_ai_weight",
        },
        "metric_bindings": {
            "nation.provinceCount": "NationEconomyBook.GetNation(tag).provinceCount",
            "nation.portCount": "NationEconomyBook.GetNation(tag).portCount",
            "nation.totalDevelopment": "NationEconomyBook.GetNation(tag).totalDev",
            "nation.totalIncome": "NationEconomyBook.GetNation(tag).taxIncome + tradeIncome + productionIncome",
            "nation.cashMonthsOfIncome": "Data.Money / max(1, nation.totalIncome)",
            "nation.manpowerRatio": "Data.Manpower / max(1, Data.MaxManpower)",
            "nation.tradeIncome": "Workspace.Nations.<tag>.Data.TradeIncome",
            "country.cash": "Workspace.Nations.<tag>.Data.Money.Income",
            "country.stability": "Workspace.Nations.<tag>.Data.Stability",
            "country.prestige": "Workspace.Nations.<tag>.Data.Prestige",
            "country.manpower": "Workspace.Nations.<tag>.Data.Manpower",
            "country.ships": "Workspace.Nations.<tag>.Data.Ships",
            "country.warExhaustion": "Workspace.Nations.<tag>.Data.WarExhaustion",
            "country.unrest": "Workspace.Nations.<tag>.Data.Unrest",
            "country.overextension": "Workspace.Nations.<tag>.Data.OverextensionValue",
            "country.religionKnown": "Data.Religion existe e não está vazia",
            "country.technologyPower": "Data.TechnologyPower (criar se ainda não existir)",
            "loans.count": "len(Workspace.Nations.<tag>.Data.Info.LoansPayingOff)",
            "war.atWar": "WarService / _G.EU4IsAtWar(tag, otherTag)",
            "culture.acceptedCount": "quantidade de itens em Data.AcceptedCultures",
            "colonies.count": "índice de províncias coloniais por país (criar se ainda não existir)",
            "conversion.activeCount": "índice de conversões ativas (criar se ainda não existir)",
            "diplomacy.hasEligibleBorderClaim": "índice de fronteira com província estrangeira reivindicável",
            "diplomacy.hasPeacefulNeighbor": "índice de vizinho sem guerra ativa",
            "diplomacy.hasNonAlliedNeighbor": "índice de vizinho que não é aliado",
            "diplomacy.isEmbargoed": "TradeEmbargoBook/EventState de diplomacia (criar se ainda não existir)",
            "province.development": "ProvinceState index; selecionar antes de abrir o popup",
            "province.isCapital": "ProvinceState index; selecionar antes de abrir o popup",
            "province.unrest": "ProvinceState index; selecionar antes de abrir o popup",
            "province.cultureAccepted": "ProvinceState + Data.AcceptedCultures; selecionar antes de abrir o popup",
            "province.hasFort": "atributo de construção no ProvinceState; selecionar antes de abrir o popup",
        },
        "events": events,
    }

    args.output.mkdir(parents=True, exist_ok=True)
    json_path = args.output / "eventos_popup_jogo_planejados.json"
    json_path.write_text(json.dumps(runtime, ensure_ascii=False, indent=2) + "\n", encoding="utf-8")

    csv_rows = []
    for item in events:
        activation = item["activation"]
        pool = POOL_CONFIG[activation["pool"]]
        chance = activation["weight"] / (pool["no_event_weight"] + activation["weight"]) * 100
        csv_rows.append(
            {
                "id": item["id"],
                "title_pt": item["title_pt"],
                "category": item["category"],
                "priority": item["priority"],
                "source_eu4_event": item["source_eu4"]["event_id"],
                "source_eu4_title": item["source_eu4"]["title"],
                "activation_pool": activation["pool"],
                "check_every_months": pool["check_every_months"],
                "weight": activation["weight"],
                "no_event_weight": pool["no_event_weight"],
                "chance_if_only_eligible_percent": f"{chance:.3f}",
                "event_cooldown_months": activation["event_cooldown_months"],
                "global_popup_cooldown_months": activation["global_popup_cooldown_months"],
                "eligibility_summary": " | ".join(summarize_condition(rule) for rule in item["eligibility"]["all"]),
                "target": item["target"],
                "options": " | ".join(choice_item["label_pt"] for choice_item in item["choices"]),
                "effects_summary": " / ".join(
                    "; ".join(summarize_effect(effect) for effect in choice_item["effects"])
                    for choice_item in item["choices"]
                ),
                "adapters": " | ".join(item["runtime_dependencies"]),
                "readiness": item["readiness"],
            }
        )
    csv_fields = list(csv_rows[0].keys())
    write_csv(args.output / "eventos_popup_jogo_planejados.csv", csv_rows, csv_fields)

    with args.source.open(encoding="utf-8-sig", newline="") as handle:
        source_rows = list(csv.DictReader(handle))
    inspiration_map: dict[str, list[str]] = {}
    for item in events:
        inspiration_map.setdefault(item["source_eu4"]["event_id"], []).append(item["id"])

    triage_rows = []
    triage_counts: Counter[str] = Counter()
    for row in source_rows:
        stage, reason, replacement = feature_reason(row, inspiration_map)
        triage_counts[stage] += 1
        triage_rows.append(
            {
                "event_id": row.get("event_id", ""),
                "title_en": row.get("title_en", ""),
                "category": row.get("category", ""),
                "source_file": row.get("source_file", ""),
                "activation_source": row.get("dispatch", ""),
                "triggered_only": row.get("triggered_only", ""),
                "source_mtth": row.get("source_mtth", row.get("base_mtth", "")),
                "source_trigger": row.get("trigger_summary", ""),
                "source_effects": row.get("effect_summary", ""),
                "source_conversion_status": row.get("conversion_status", ""),
                "planned_stage": stage,
                "planning_reason": reason,
                "curated_event_id": replacement,
            }
        )
    triage_rows.sort(key=lambda row: (row["planned_stage"], row["event_id"]))
    write_csv(args.output / "triagem_popup_geral_para_jogo.csv", triage_rows, list(triage_rows[0].keys()))
    (args.output / "plano_ativacao_popup_roblox.md").write_text(build_readme(len(events), triage_counts), encoding="utf-8")

    print(f"planned_events={len(events)}")
    print(f"json={json_path}")
    print(f"csv={args.output / 'eventos_popup_jogo_planejados.csv'}")
    print(f"triage_rows={len(triage_rows)}")
    print("triage=" + ", ".join(f"{key}:{value}" for key, value in sorted(triage_counts.items())))


if __name__ == "__main__":
    main()
