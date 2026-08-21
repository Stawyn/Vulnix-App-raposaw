let installedExePath = null

// ── Tela inicial ──────────────────────────────────────────────────────────────
async function init() {
    const defaultPath = await window.installer.getDefaultPath()
    document.getElementById('installPath').value = defaultPath

    // Fechar
    document.getElementById('btnClose').addEventListener('click', () =>
        window.installer.closeWindow()
    )

    // Instalar
    document.getElementById('btnInstall').addEventListener('click', startInstall)

    // Escutar progresso
    window.installer.onProgress(({ step, pct, msg }) => {
        document.getElementById('progressFill').style.width = pct + '%'
        document.getElementById('progressPct').textContent  = pct + '%'
        document.getElementById('installMsg').textContent   = msg

        if (step === 'done') {
            setTimeout(() => showScreen('done'), 600)
        }
    })

    // Tela concluido
    document.getElementById('btnLaunch').addEventListener('click', () => {
        window.installer.launchApp(installedExePath)
    })
    document.getElementById('btnClose2').addEventListener('click', () =>
        window.installer.closeWindow()
    )
}

async function startInstall() {
    const installPath = document.getElementById('installPath').value
    if (!installPath) return

    showScreen('installing')

    const result = await window.installer.install(installPath)
    if (result.ok) {
        installedExePath = result.exePath
    } else {
        document.getElementById('installMsg').textContent = 'Erro: ' + result.error
    }
}

function showScreen(name) {
    document.querySelectorAll('.screen').forEach(s => s.classList.add('hidden'))
    const map = { welcome: 'screenWelcome', installing: 'screenInstalling', done: 'screenDone' }
    document.getElementById(map[name])?.classList.remove('hidden')
}

init()
