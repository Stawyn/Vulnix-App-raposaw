param(
    [string]$ProjectRoot = (Resolve-Path (Join-Path $PSScriptRoot "..\..")).Path
)

$ProjectRoot = [System.IO.Path]::GetFullPath($ProjectRoot.Trim('"'))
$electronBuilderFile = Join-Path $ProjectRoot "frontend\vendor\nativephp\desktop\resources\electron\electron-builder.mjs"

if (-not (Test-Path -LiteralPath $electronBuilderFile)) {
    Write-Host "[AVISO] electron-builder.mjs do NativePHP ainda nao existe. Rode .\vulnix.bat e escolha a opcao 3 ou 4."
    exit 0
}

$content = Get-Content -LiteralPath $electronBuilderFile -Raw
$patched = $content

if ($patched -notmatch "NATIVEPHP_WINDOWS_SIGN") {
    $pattern = "win:\s*\{\r?\n\s*executableName: fileName,"
    $replacement = @"
win: {
        executableName: fileName,
        signAndEditExecutable: process.env.NATIVEPHP_WINDOWS_SIGN === 'true',
        forceCodeSigning: false,
        verifyUpdateCodeSignature: false,
"@

    $patched = [regex]::Replace($patched, $pattern, $replacement, 1)
}

if ($patched -notmatch "NATIVEPHP_WINDOWS_TARGET") {
    $pattern = "win:\s*\{\r?\n\s*executableName: fileName,"
    $replacement = @"
win: {
        executableName: fileName,
        target: process.env.NATIVEPHP_WINDOWS_TARGET || 'dir',
"@

    $patched = [regex]::Replace($patched, $pattern, $replacement, 1)
} else {
    $patched = $patched -replace "target:\s*process\.env\.NATIVEPHP_WINDOWS_TARGET\s*\|\|\s*'portable'", "target: process.env.NATIVEPHP_WINDOWS_TARGET || 'dir'"
}

if ($patched -eq $content) {
    Write-Host "[OK] Patch do NativePHP Electron ja aplicado."
} else {
    $utf8NoBom = New-Object System.Text.UTF8Encoding $False
    [System.IO.File]::WriteAllText($electronBuilderFile, $patched, $utf8NoBom)
    Write-Host "[OK] Patch aplicado: build Windows em pasta portatil e sem assinatura automatica."
}

$buildCommandFile = Join-Path $ProjectRoot "frontend\vendor\nativephp\desktop\src\Drivers\Electron\Commands\BuildCommand.php"

function Replace-Once {
    param(
        [string]$InputText,
        [string]$Pattern,
        [string]$Replacement
    )

    $evaluator = [System.Text.RegularExpressions.MatchEvaluator] { param($match) $Replacement }
    return [System.Text.RegularExpressions.Regex]::Replace($InputText, $Pattern, $evaluator, 1)
}

if (Test-Path -LiteralPath $buildCommandFile) {
    $buildCommand = Get-Content -LiteralPath $buildCommandFile -Raw
    $originalBuildCommand = $buildCommand

    if ($buildCommand -notmatch "Falha ao atualizar dependencias Electron") {
        $updatePattern = @'
Process::path\(ElectronServiceProvider::electronPath\(\)\)\r?\n\s*->env\(\$this->getEnvironmentVariables\(\)\)\r?\n\s*->forever\(\)\r?\n\s*->run\('npm ci', function \(string \$type, string \$output\) \{\r?\n\s*echo \$output;\r?\n\s*\}\);
'@
        $updateReplacement = @'
$result = Process::path(ElectronServiceProvider::electronPath())
            ->env($this->getEnvironmentVariables())
            ->forever()
            ->run('npm ci', function (string $type, string $output) {
                echo $output;
            });

        if ($result->failed()) {
            throw new \RuntimeException('Falha ao atualizar dependencias Electron do NativePHP.');
        }
'@
        $buildCommand = Replace-Once -InputText $buildCommand -Pattern $updatePattern -Replacement $updateReplacement
    }

    if ($buildCommand -notmatch "Falha ao executar build Electron NativePHP") {
        $runPattern = @'
Process::path\(ElectronServiceProvider::electronPath\(\)\)\r?\n\s*->env\(\$this->getEnvironmentVariables\(\)\)\r?\n\s*->forever\(\)\r?\n\s*->tty\(SymfonyProcess::isTtySupported\(\) && ! \$this->option\('no-interaction'\)\)\r?\n\s*->run\("npm run \{\$this->buildCommand\}:\{\$this->buildOS\}", function \(string \$type, string \$output\) \{\r?\n\s*echo \$output;\r?\n\s*\}\);
'@
        $runReplacement = @'
$result = Process::path(ElectronServiceProvider::electronPath())
            ->env($this->getEnvironmentVariables())
            ->forever()
            ->tty(SymfonyProcess::isTtySupported() && ! $this->option('no-interaction'))
            ->run("npm run {$this->buildCommand}:{$this->buildOS}", function (string $type, string $output) {
                echo $output;
            });

        if ($result->failed()) {
            throw new \RuntimeException("Falha ao executar build Electron NativePHP para {$this->buildOS}.");
        }
'@
        $buildCommand = Replace-Once -InputText $buildCommand -Pattern $runPattern -Replacement $runReplacement
    }

    if ($buildCommand -ne $originalBuildCommand) {
        $utf8NoBom = New-Object System.Text.UTF8Encoding $False
        [System.IO.File]::WriteAllText($buildCommandFile, $buildCommand, $utf8NoBom)
        Write-Host "[OK] Patch aplicado: NativePHP agora falha o build quando o Electron falha."
    }
}

function Remove-LegacyNativeElectronWindowChromePatch {
    param(
        [string]$ElectronRoot
    )

    if (-not (Test-Path -LiteralPath $ElectronRoot)) {
        return
    }

    # Only scan src and electron-plugin to avoid recursively traversing node_modules
    $dirs = @(
        $ElectronRoot,
        (Join-Path $ElectronRoot "src"),
        (Join-Path $ElectronRoot "electron-plugin")
    ) | Where-Object { Test-Path -LiteralPath $_ }

    $patchedFiles = Get-ChildItem -Path $dirs -File -Include *.js,*.mjs,*.cjs,*.ts -ErrorAction SilentlyContinue |
        Where-Object {
            Select-String -LiteralPath $_.FullName -Pattern "VULNIX_CUSTOM_WINDOW_CHROME" -Quiet
        }

    if (-not $patchedFiles) {
        return
    }

    foreach ($file in $patchedFiles) {
        $source = Get-Content -LiteralPath $file.FullName -Raw
        $patchedSource = [regex]::Replace(
            $source,
            "(?m)^\s*// VULNIX_CUSTOM_WINDOW_CHROME\r?\n\s*autoHideMenuBar:\s*true,\r?\n\s*titleBarStyle:\s*process\.platform === 'darwin' \? 'hiddenInset' : 'hidden',\r?\n\s*titleBarOverlay:\s*process\.platform === 'darwin' \? false : \{\r?\n\s*color:\s*'#0f1117',\r?\n\s*symbolColor:\s*'#cbd5e1',\r?\n\s*height:\s*48,\r?\n\s*\},\r?\n",
            ""
        )

        if ($patchedSource -ne $source) {
            $utf8NoBom = New-Object System.Text.UTF8Encoding $False
            [System.IO.File]::WriteAllText($file.FullName, $patchedSource, $utf8NoBom)
            Write-Host "[OK] Patch antigo de titlebar do Electron removido. A barra customizada agora fica no Laravel."
        }
    }
}

function Patch-NativeElectronMaximizeToggle {
    param(
        [string]$ElectronRoot
    )

    if (-not (Test-Path -LiteralPath $ElectronRoot)) {
        return
    }

    $windowApiFiles = @(
        (Join-Path $ElectronRoot "electron-plugin\src\server\api\window.ts"),
        (Join-Path $ElectronRoot "electron-plugin\dist\server\api\window.js")
    )

    foreach ($file in $windowApiFiles) {
        if (-not (Test-Path -LiteralPath $file)) {
            continue
        }

        $source = Get-Content -LiteralPath $file -Raw

        if ($source -match "VULNIX_MAXIMIZE_TOGGLE") {
            continue
        }

        $pattern = "router\.post\('/maximize', \(req, res\) => \{\r?\n\s*const \{ id \} = req\.body;\r?\n\s*(?:var _a;\r?\n\s*)?(?:state\.windows\[id\]\?\.maximize\(\);|\(_a = state\.windows\[id\]\) === null \|\| _a === void 0 \? void 0 : _a\.maximize\(\);)\r?\n\s*res\.sendStatus\(200\);\r?\n\}\);"
        $replacement = @'
router.post('/maximize', (req, res) => {
    const { id } = req.body;
    const window = state.windows[id];

    // VULNIX_MAXIMIZE_TOGGLE
    if (window) {
        if (window.isFullScreen()) {
            window.setFullScreen(false);
        } else if (window.isMaximized()) {
            window.unmaximize();
        } else {
            window.maximize();
        }
    }

    res.sendStatus(200);
});
'@

        $patchedSource = [regex]::Replace($source, $pattern, $replacement, 1)

        if ($patchedSource -ne $source) {
            $utf8NoBom = New-Object System.Text.UTF8Encoding $False
            [System.IO.File]::WriteAllText($file, $patchedSource, $utf8NoBom)
            Write-Host "[OK] Patch aplicado: botao maximizar agora alterna maximizar/restaurar."
        }
    }
}

function Patch-NativeElectronGpuFallback {
    param(
        [string]$ElectronRoot
    )

    $mainFile = Join-Path $ElectronRoot "src\main\index.js"
    if (-not (Test-Path -LiteralPath $mainFile)) {
        return
    }

    $source = Get-Content -LiteralPath $mainFile -Raw
    if ($source -match "VULNIX_DISABLE_GPU") {
        if ($source -notmatch "appendSwitch\('no-sandbox'\)") {
            $patchedExistingSource = $source.Replace("app.commandLine.appendSwitch('disable-gpu');", "app.commandLine.appendSwitch('disable-gpu');`r`napp.commandLine.appendSwitch('no-sandbox');")
            if ($patchedExistingSource -ne $source) {
                $utf8NoBom = New-Object System.Text.UTF8Encoding $False
                [System.IO.File]::WriteAllText($mainFile, $patchedExistingSource, $utf8NoBom)
                Write-Host "[OK] Patch aplicado: Electron inicia sem sandbox do Chromium em Windows restrito/VM."
            }
        }
        return
    }

    $needle = "import path from 'path';"
    $replacement = @"
import path from 'path';

// VULNIX_DISABLE_GPU
// Some clean Windows/VM machines crash Electron's GPU process before the window appears.
app.disableHardwareAcceleration();
app.commandLine.appendSwitch('disable-gpu');
app.commandLine.appendSwitch('no-sandbox');
"@

    $patchedSource = $source.Replace($needle, $replacement)
    if ($patchedSource -ne $source) {
        $utf8NoBom = New-Object System.Text.UTF8Encoding $False
        [System.IO.File]::WriteAllText($mainFile, $patchedSource, $utf8NoBom)
        Write-Host "[OK] Patch aplicado: Electron inicia com GPU desativada para evitar crash em Windows limpo/VM."
    }
}

$electronRoot = Join-Path $ProjectRoot "frontend\vendor\nativephp\desktop\resources\electron"
Remove-LegacyNativeElectronWindowChromePatch -ElectronRoot $electronRoot
Patch-NativeElectronMaximizeToggle -ElectronRoot $electronRoot
Patch-NativeElectronGpuFallback -ElectronRoot $electronRoot
