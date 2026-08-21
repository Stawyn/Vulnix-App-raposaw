$src = @"
using System;
using System.IO;
using System.Diagnostics;
using System.Security.Principal;
using System.Windows.Forms;

class VulnixLauncher {
    static void Main() {
        try {
            string root = AppDomain.CurrentDomain.BaseDirectory;
            string trimmed = root.TrimEnd('\\');
            if (trimmed.EndsWith("scripts\\lib", StringComparison.OrdinalIgnoreCase))
                root = Path.GetFullPath(Path.Combine(root, "..", "..")) + "\\";
            else if (trimmed.EndsWith("scripts", StringComparison.OrdinalIgnoreCase))
                root = Path.GetFullPath(Path.Combine(root, "..")) + "\\";

            string script    = root + @"scripts\vulnix-menu.ps1";
            string alacritty = root + @"scripts\assets\alacritty.exe";
            string config    = root + @"scripts\assets\alacritty.toml";
            string psArgs    = "-NoProfile -ExecutionPolicy Bypass -File \"" + script + "\"";

            bool isAdmin = new WindowsPrincipal(WindowsIdentity.GetCurrent())
                               .IsInRole(WindowsBuiltInRole.Administrator);

            // Windows Terminal (Store app) nao pode ser lancado de processo elevado
            if (!isAdmin && IsOnPath("wt.exe")) {
                Launch("wt.exe", "--title \"Vulnix Toolkit\" powershell.exe " + psArgs);
                return;
            }

            // Alacritty bundled
            if (File.Exists(alacritty)) {
                Launch(alacritty, "--config-file \"" + config + "\" -e powershell.exe " + psArgs);
                return;
            }

            // Fallback PowerShell
            Launch("powershell.exe", psArgs);
        }
        catch (Exception ex) {
            string log = Path.Combine(Path.GetTempPath(), "vulnix-launcher.log");
            File.WriteAllText(log, ex.ToString());
            MessageBox.Show(
                "Erro ao iniciar o Vulnix:\n\n" + ex.Message + "\n\nLog: " + log,
                "Vulnix", MessageBoxButtons.OK, MessageBoxIcon.Error);
        }
    }

    static void Launch(string exe, string args) {
        var p = new ProcessStartInfo(exe, args);
        p.UseShellExecute = true;
        p.WindowStyle     = ProcessWindowStyle.Normal;
        Process.Start(p);
    }

    static bool IsOnPath(string exe) {
        foreach (string dir in (Environment.GetEnvironmentVariable("PATH") ?? "").Split(';')) {
            try { if (File.Exists(Path.Combine(dir.Trim(), exe))) return true; }
            catch { }
        }
        return false;
    }
}
"@

$scriptsDir = Split-Path $PSScriptRoot -Parent
$root       = Split-Path $scriptsDir -Parent
$out        = Join-Path $root       "vulnix.exe"
$ico        = Join-Path $scriptsDir "assets\vulnix.ico"
$manifest   = Join-Path $scriptsDir "assets\vulnix.manifest"
$cs  = [IO.Path]::GetTempFileName() -replace '\.tmp$', '.cs'

# Salva o source C# num arquivo temporario
[IO.File]::WriteAllText($cs, $src, [Text.Encoding]::UTF8)

# Localiza o csc.exe do .NET Framework
$csc = Get-ChildItem "C:\Windows\Microsoft.NET\Framework*\v4*\csc.exe" |
       Sort-Object FullName -Descending | Select-Object -First 1 -ExpandProperty FullName

if (-not $csc) { throw "csc.exe nao encontrado. .NET Framework 4.x necessario." }

$cscArgs = @(
    "/nologo",
    "/target:winexe",
    "/optimize+",
    "/out:$out",
    $cs
)

$cscArgs += "/reference:System.Windows.Forms.dll"
$cscArgs += "/reference:System.dll"
if (Test-Path $ico)      { $cscArgs += "/win32icon:$ico";         Write-Host "Usando icone: $ico" }
if (Test-Path $manifest) { $cscArgs += "/win32manifest:$manifest"; Write-Host "Usando manifest (requireAdministrator)" }

& $csc @cscArgs

Remove-Item $cs -ErrorAction SilentlyContinue

if (Test-Path $out) {
    Write-Host "Compilado: $out ($([math]::Round((Get-Item $out).Length/1KB))KB)"
} else {
    throw "Compilacao falhou."
}
