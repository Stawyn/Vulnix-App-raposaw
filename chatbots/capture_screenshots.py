import os
import sys
import time
from pathlib import Path
from playwright.sync_api import sync_playwright

# Configuração de caminhos
BASE_DIR = Path(__file__).resolve().parent
SCREENSHOTS_DIR = BASE_DIR / "static" / "screenshots"
SCREENSHOTS_DIR.mkdir(parents=True, exist_ok=True)

TARGET_BASE = "http://127.0.0.1:8100"

def capture():
    print("\n[INFO] Iniciando capturas de tela do Vulnix...")
    
    with sync_playwright() as p:
        # Lança Chromium headless
        browser = p.chromium.launch(headless=True)
        # Configura tamanho padrão de janela adequado (Desktop 1360x820)
        context = browser.new_context(viewport={"width": 1360, "height": 820})
        page = context.new_page()

        try:
            # ── 1. Dashboard ──────────────────────────────────────
            print("[1/8] Acessando Dashboard...")
            page.goto(f"{TARGET_BASE}/", wait_until="networkidle")
            page.wait_for_timeout(1000) # tempo para Alpine e animações do gauge
            
            # Print da página inteira do Dashboard
            page.screenshot(path=str(SCREENSHOTS_DIR / "dashboard.png"))
            print("  -> dashboard.png salvo.")

            # Print do elemento de Nível de Risco
            try:
                # Localiza a div do painel de risco
                page.locator(".vx-priority-panel").screenshot(path=str(SCREENSHOTS_DIR / "nivel-risco.png"))
                print("  -> nivel-risco.png salvo.")
            except Exception as e:
                print(f"  [AVISO] Não foi possível capturar o widget de nível de risco: {e}")

            # Print dos alvos prioritários
            try:
                # O segundo painel na grade principal do dashboard
                page.locator(".vx-dashboard-main-grid > div:nth-child(2)").screenshot(path=str(SCREENSHOTS_DIR / "alvos-prioritarios.png"))
                print("  -> alvos-prioritarios.png salvo.")
            except Exception as e:
                print(f"  [AVISO] Não foi possível capturar o widget de alvos prioritários: {e}")

            # Print das varreduras recentes
            try:
                page.locator(".vx-dashboard-lower-grid > div:nth-child(1)").screenshot(path=str(SCREENSHOTS_DIR / "varreduras-recentes.png"))
                print("  -> varreduras-recentes.png salvo.")
            except Exception as e:
                print(f"  [AVISO] Não foi possível capturar o widget de varreduras recentes: {e}")

            # ── 2. Lista de Alvos ──────────────────────────────────
            print("[2/8] Acessando Lista de Alvos...")
            page.goto(f"{TARGET_BASE}/targets", wait_until="networkidle")
            page.wait_for_timeout(800)
            page.screenshot(path=str(SCREENSHOTS_DIR / "alvos-lista.png"))
            print("  -> alvos-lista.png salvo.")

            # ── 3. Formulário de Novo Alvo ─────────────────────────
            print("[3/8] Acessando Cadastro de Novo Alvo...")
            page.goto(f"{TARGET_BASE}/targets/create", wait_until="networkidle")
            page.wait_for_timeout(800)
            page.screenshot(path=str(SCREENSHOTS_DIR / "alvo-novo.png"))
            print("  -> alvo-novo.png salvo.")

            # ── 4. Lista de Varreduras ─────────────────────────────
            print("[4/8] Acessando Lista de Varreduras...")
            page.goto(f"{TARGET_BASE}/scans", wait_until="networkidle")
            page.wait_for_timeout(800)
            page.screenshot(path=str(SCREENSHOTS_DIR / "varreduras-lista.png"))
            print("  -> varreduras-lista.png salvo.")

            # ── 5. Formulário de Novo Scan ─────────────────────────
            print("[5/8] Acessando Criação de Novo Scan...")
            page.goto(f"{TARGET_BASE}/scans/create", wait_until="networkidle")
            page.wait_for_timeout(800)
            page.screenshot(path=str(SCREENSHOTS_DIR / "varredura-nova.png"))
            print("  -> varredura-nova.png salvo.")

            # ── 6. Detalhe e Progresso de Varredura ────────────────
            print("[6/8] Acessando Detalhe de Varredura ativa...")
            # Procuramos o primeiro scan no banco para abrir os detalhes
            # Caso não haja scans, abriremos uma rota genérica ou criaremos print vazio
            page.goto(f"{TARGET_BASE}/scans", wait_until="networkidle")
            page.wait_for_timeout(800)
            first_row = page.locator(".ax-table tbody tr").first
            if first_row.is_visible():
                first_row.click()
                page.wait_for_load_state("networkidle")
                page.wait_for_timeout(1000)
                page.screenshot(path=str(SCREENSHOTS_DIR / "varredura-detalhe.png"))
                print("  -> varredura-detalhe.png salvo.")
                
                try:
                    # Captura o progresso (círculo e mensagens)
                    page.locator(".vx-risk-top-layout").first.screenshot(path=str(SCREENSHOTS_DIR / "varredura-progresso.png"))
                    print("  -> varredura-progresso.png salvo.")
                except Exception as e:
                    print(f"  [AVISO] Não foi possível capturar o widget de progresso: {e}")
            else:
                print("  [AVISO] Nenhum scan encontrado no banco para tirar print de detalhes de varredura.")

            # ── 7. Lista de Vulnerabilidades ───────────────────────
            print("[7/8] Acessando Central de Vulnerabilidades...")
            page.goto(f"{TARGET_BASE}/vulnerabilities", wait_until="networkidle")
            page.wait_for_timeout(800)
            page.screenshot(path=str(SCREENSHOTS_DIR / "vulnerabilidades-lista.png"))
            print("  -> vulnerabilidades-lista.png salvo.")
            
            # Print do detalhe de vulnerabilidade (se houver alguma na tabela)
            first_vuln = page.locator(".ax-table tbody tr").first
            if first_vuln.is_visible():
                first_vuln.click()
                page.wait_for_timeout(800)
                # Tira screenshot do drawer lateral ou da página
                page.screenshot(path=str(SCREENSHOTS_DIR / "vulnerabilidade-detalhe.png"))
                print("  -> vulnerabilidade-detalhe.png salvo.")

            # ── 8. Módulo de Descoberta (Discovery) ─────────────────
            print("[8/8] Acessando Módulo de Descoberta...")
            page.goto(f"{TARGET_BASE}/discovery", wait_until="networkidle")
            page.wait_for_timeout(800)
            page.screenshot(path=str(SCREENSHOTS_DIR / "descoberta.png"))
            print("  -> descoberta.png salvo.")

        except Exception as err:
            print(f"\n[ERRO] Falha durante as capturas: {err}")
        finally:
            browser.close()
            print("\n[INFO] Processo de capturas finalizado com sucesso!")

if __name__ == "__main__":
    capture()
