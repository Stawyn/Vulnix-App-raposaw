// Documentação leiga: documentacao-leiga/installer/00_INSTALLER.md
const { app, BrowserWindow, ipcMain, shell, dialog } = require('electron')
const path = require('path')
const fs   = require('fs')
const os   = require('os')

// Captura erros nao tratados e mostra dialog
process.on('uncaughtException', (err) => {
    const log = path.join(os.tmpdir(), 'vulnix-installer.log')
    fs.writeFileSync(log, err.stack || err.toString())
    dialog.showErrorBox('Vulnix Installer — Erro', err.message + '\n\nLog: ' + log)
    app.quit()
})

let win

function createWindow() {
    win = new BrowserWindow({
        width:           420,
        height:          540,
        resizable:       false,
        frame:           false,
        transparent:     false,
        center:          true,
        backgroundColor: '#0f1117',
        icon:            path.join(__dirname, 'assets', 'vulnix.ico'),
        webPreferences: {
            preload:          path.join(__dirname, 'preload.js'),
            contextIsolation: true,
            nodeIntegration:  false,
        },
    })

    win.loadFile(path.join(__dirname, 'src', 'index.html'))
}

app.whenReady().then(createWindow)
app.on('window-all-closed', () => app.quit())

// ── IPC handlers ──────────────────────────────────────────────────────────────

ipcMain.handle('get-default-path', () =>
    path.join(os.homedir(), 'AppData', 'Local', 'Vulnix')
)

ipcMain.handle('install', async (event, installPath) => {
    const send = (step, pct, msg) =>
        win.webContents.send('install-progress', { step, pct, msg })

    try {
        // 1. Criar diretório de destino
        send('creating', 5, 'Criando diretorio...')
        fs.mkdirSync(installPath, { recursive: true })

        // 2. Copiar arquivos do app bundled
        const appSrc = path.join(process.resourcesPath, 'app')
        send('copying', 15, 'Copiando arquivos...')
        await copyDir(appSrc, installPath, (pct) =>
            send('copying', 15 + Math.round(pct * 0.70), 'Copiando arquivos...')
        )

        // 3. Atalho no Desktop
        send('shortcut', 90, 'Criando atalho...')
        const exeName  = fs.readdirSync(installPath).find(f => f.endsWith('.exe') && !f.includes('nstall'))
        const exePath  = path.join(installPath, exeName || 'vulnix.exe')
        const desktop  = path.join(os.homedir(), 'Desktop', 'Vulnix.lnk')
        createShortcut(exePath, desktop)

        send('done', 100, 'Instalacao concluida!')
        return { ok: true, exePath }

    } catch (err) {
        send('error', 100, 'Erro: ' + err.message)
        return { ok: false, error: err.message }
    }
})

ipcMain.handle('launch-app', (event, exePath) => {
    shell.openPath(exePath)
    setTimeout(() => app.quit(), 800)
})

ipcMain.on('close-window', () => app.quit())

// ── Helpers ───────────────────────────────────────────────────────────────────

async function copyDir(src, dest, onProgress) {
    if (!fs.existsSync(src)) return
    const entries = getAllFiles(src)
    const total   = entries.length

    for (let i = 0; i < total; i++) {
        const srcFile  = entries[i]
        const relative = path.relative(src, srcFile)
        const destFile = path.join(dest, relative)
        fs.mkdirSync(path.dirname(destFile), { recursive: true })
        fs.copyFileSync(srcFile, destFile)
        if (onProgress) onProgress((i + 1) / total)
    }
}

function getAllFiles(dir, files = []) {
    for (const entry of fs.readdirSync(dir, { withFileTypes: true })) {
        const full = path.join(dir, entry.name)
        entry.isDirectory() ? getAllFiles(full, files) : files.push(full)
    }
    return files
}

function createShortcut(target, linkPath) {
    try {
        const vbs = `
Set oWS = WScript.CreateObject("WScript.Shell")
Set oLink = oWS.CreateShortcut("${linkPath.replace(/\\/g, '\\\\')}")
oLink.TargetPath = "${target.replace(/\\/g, '\\\\')}"
oLink.Save
`
        const tmp = path.join(os.tmpdir(), 'mk_shortcut.vbs')
        fs.writeFileSync(tmp, vbs)
        require('child_process').execSync(`cscript //nologo "${tmp}"`)
        fs.unlinkSync(tmp)
    } catch (_) { /* shortcut opcional */ }
}
