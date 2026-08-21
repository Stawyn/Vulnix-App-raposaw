# tools/build-installer.ps1
# Compila o instalador Vulnix (C# nativo, estilo Discord)
# Pre-requisito: frontend\nativephp\electron\dist\win-unpacked\ deve existir
# (opcao [4] no menu; o instalador auxiliar pode ser executado manualmente)

param(
    [string]$AppDir = "",
    [string]$Out    = ""
)

$root = Split-Path $PSScriptRoot -Parent
if (-not $AppDir) {
    $AppDir = Join-Path $root "frontend\nativephp\electron\dist\win-unpacked"
}
if (-not $Out) {
    $outDir = Join-Path $root "dist\windows"
    if (-not (Test-Path $outDir)) { New-Item -ItemType Directory -Path $outDir | Out-Null }
    $Out = Join-Path $outDir "vulnix-setup.exe"
}

$ico      = Join-Path $root "tools\terminal\vulnix.ico"
$manifest = Join-Path $root "tools\vulnix-installer.manifest"
$logo     = Join-Path $root "installer\assets\logo.png"

Write-Host ""
Write-Host "  Vulnix Installer Builder" -ForegroundColor Cyan
Write-Host "  -----------------------------------------------"

# ── 1. Verifica app ───────────────────────────────────────────────────────────
if (-not (Test-Path (Join-Path $AppDir "vulnix.exe"))) {
    Write-Host ""
    Write-Host "  [ERRO] App nao encontrado em:" -ForegroundColor Red
    Write-Host "  $AppDir" -ForegroundColor DarkGray
    Write-Host ""
    Write-Host "  Execute a opcao [4] (Gerar pacote portatil) primeiro," -ForegroundColor Yellow
    Write-Host "  depois volte e execute [I] para gerar o instalador." -ForegroundColor Yellow
    exit 1
}

# ── 2. Comprime o app em zip ──────────────────────────────────────────────────
Write-Host ""
Write-Host "  [1/3] Comprimindo app..." -ForegroundColor Cyan

Add-Type -AssemblyName System.IO.Compression.FileSystem

$zipPath = [IO.Path]::GetTempFileName() -replace '\.tmp$', '.zip'
if (Test-Path $zipPath) { Remove-Item $zipPath -Force }
[IO.Compression.ZipFile]::CreateFromDirectory($AppDir, $zipPath,
    [IO.Compression.CompressionLevel]::Optimal, $false)

$zipMB = [math]::Round((Get-Item $zipPath).Length / 1MB, 1)
Write-Host "  App comprimido: $zipMB MB"

# ── 3. C# source (instalador discord-style) ───────────────────────────────────
Write-Host ""
Write-Host "  [2/3] Compilando instalador..." -ForegroundColor Cyan

$src = @"
using System;
using System.Diagnostics;
using System.Drawing;
using System.Drawing.Drawing2D;
using System.IO;
using System.IO.Compression;
using System.Reflection;
using System.Runtime.InteropServices;
using System.Threading;
using System.Windows.Forms;

class VulnixSetup : Form
{
    // ── Cores (identidade visual Vulnix) ──────────────────────────────────────
    static readonly Color C_BG      = Color.FromArgb(0x0f, 0x11, 0x17);
    static readonly Color C_CARD    = Color.FromArgb(0x16, 0x19, 0x22);
    static readonly Color C_PRIMARY = Color.FromArgb(0x7c, 0x3a, 0xed);
    static readonly Color C_PLIGHT  = Color.FromArgb(0xa0, 0x50, 0xff);
    static readonly Color C_TEXT    = Color.FromArgb(0xf1, 0xf5, 0xf9);
    static readonly Color C_DIM     = Color.FromArgb(0x64, 0x74, 0x8b);
    static readonly Color C_TRACK   = Color.FromArgb(0x1e, 0x22, 0x2e);

    Panel  _track, _fill;
    Label  _lblStatus, _lblPct;
    int    _shimX;
    System.Windows.Forms.Timer _shimTimer;
    Image  _logoImg;

    // ── WM_NCHITTEST para arrastar janela sem borda ───────────────────────────
    protected override void WndProc(ref Message m) {
        base.WndProc(ref m);
        if (m.Msg == 0x84 && (int)m.Result == 1)   // WM_NCHITTEST / HTCLIENT
            m.Result = (IntPtr)2;                   // HTCAPTION -> arrasta
    }
    // Botoes precisam recapturar o mouse
    static void FixClick(Control c) {
        c.MouseDown += (s,e) => { };   // registra handler vazio para WndProc nao roubar
    }

    [STAThread]
    static void Main() {
        Application.EnableVisualStyles();
        Application.SetCompatibleTextRenderingDefault(false);
        Application.Run(new VulnixSetup());
    }

    public VulnixSetup() {
        Text            = "Vulnix Setup";
        FormBorderStyle = FormBorderStyle.None;
        StartPosition   = FormStartPosition.CenterScreen;
        ClientSize      = new Size(480, 360);
        BackColor       = C_BG;
        ShowInTaskbar   = true;
        Font            = new Font("Segoe UI", 9f);

        // Carrega a logo embutida (recurso "logo.png")
        try {
            var asm = Assembly.GetExecutingAssembly();
            foreach (var n in asm.GetManifestResourceNames()) {
                if (n.EndsWith("logo.png")) {
                    using (var s = asm.GetManifestResourceStream(n))
                        _logoImg = Image.FromStream(s);
                    break;
                }
            }
        } catch { /* fallback no-op */ }

        BuildUI();
        Shown += (s,e) => new Thread(DoInstall) { IsBackground = true }.Start();
    }

    void BuildUI() {
        // ── Botao fechar (escape unicode pra evitar bug de encoding) ─────────
        var btnX = new Label {
            Text      = "✕",
            ForeColor = C_DIM,
            Location  = new Point(ClientSize.Width - 38, 12),
            Size      = new Size(28, 28),
            TextAlign = ContentAlignment.MiddleCenter,
            Cursor    = Cursors.Hand,
            Font      = new Font("Segoe UI", 12f, FontStyle.Bold)
        };
        btnX.Click      += (s,e) => Application.Exit();
        btnX.MouseEnter += (s,e) => ((Label)s).ForeColor = C_TEXT;
        btnX.MouseLeave += (s,e) => ((Label)s).ForeColor = C_DIM;
        FixClick(btnX);
        Controls.Add(btnX);

        // ── Card central ──────────────────────────────────────────────────────
        int cardW = 380, cardH = 240;
        var card = new Panel {
            Location  = new Point((ClientSize.Width - cardW) / 2, 50),
            Size      = new Size(cardW, cardH),
            BackColor = C_CARD
        };
        var gp = new System.Drawing.Drawing2D.GraphicsPath();
        gp.AddRoundedRectangle(new Rectangle(0,0,cardW,cardH), 18);
        card.Region = new Region(gp);
        Controls.Add(card);

        // ── Logo real (PNG embutida) ──────────────────────────────────────────
        int logoSize = 96;
        var logo = new Panel {
            Location  = new Point((card.Width - logoSize) / 2, 28),
            Size      = new Size(logoSize, logoSize),
            BackColor = Color.Transparent
        };
        logo.Paint += DrawLogo;
        card.Controls.Add(logo);

        // ── Titulo ────────────────────────────────────────────────────────────
        var t1 = new Label {
            Text      = "VULNIX",
            ForeColor = C_TEXT,
            Location  = new Point(0, 140),
            Size      = new Size(card.Width, 36),
            TextAlign = ContentAlignment.MiddleCenter,
            Font      = new Font("Segoe UI", 20f, FontStyle.Bold)
        };
        card.Controls.Add(t1);

        var t2 = new Label {
            Text      = "Vulnerability Scanner",
            ForeColor = C_DIM,
            Location  = new Point(0, 178),
            Size      = new Size(card.Width, 20),
            TextAlign = ContentAlignment.MiddleCenter,
            Font      = new Font("Segoe UI", 10f)
        };
        card.Controls.Add(t2);

        var t3 = new Label {
            Text      = "v1.0.0",
            ForeColor = Color.FromArgb(0x40, 0x48, 0x5a),
            Location  = new Point(0, 202),
            Size      = new Size(card.Width, 16),
            TextAlign = ContentAlignment.MiddleCenter,
            Font      = new Font("Segoe UI", 8f)
        };
        card.Controls.Add(t3);

        // ── Status ────────────────────────────────────────────────────────────
        _lblStatus = new Label {
            Text      = "Preparando instalacao...",
            ForeColor = C_DIM,
            Location  = new Point(0, 302),
            Size      = new Size(ClientSize.Width, 20),
            TextAlign = ContentAlignment.MiddleCenter,
            Font      = new Font("Segoe UI", 9f)
        };
        Controls.Add(_lblStatus);

        // ── Progress track ────────────────────────────────────────────────────
        int trackW = 380;
        _track = new Panel {
            Location  = new Point((ClientSize.Width - trackW) / 2, 326),
            Size      = new Size(trackW, 5),
            BackColor = C_TRACK
        };
        Controls.Add(_track);

        _fill = new Panel {
            Location  = new Point(0, 0),
            Size      = new Size(0, 5),
            BackColor = C_PRIMARY
        };
        _fill.Paint += DrawShimmer;
        _track.Controls.Add(_fill);

        _lblPct = new Label {
            Text      = "0%",
            ForeColor = C_DIM,
            Location  = new Point(0, 336),
            Size      = new Size(ClientSize.Width, 16),
            TextAlign = ContentAlignment.MiddleCenter,
            Font      = new Font("Segoe UI", 8f)
        };
        Controls.Add(_lblPct);

        // ── Shimmer timer ─────────────────────────────────────────────────────
        _shimTimer = new System.Windows.Forms.Timer { Interval = 18 };
        _shimTimer.Tick += (s,e) => {
            if (_fill.Width < 4) return;
            _shimX = (_shimX + 4) % (_fill.Width + 60);
            _fill.Invalidate();
        };
        _shimTimer.Start();
    }

    void DrawLogo(object sender, PaintEventArgs e) {
        var g = e.Graphics;
        g.SmoothingMode      = SmoothingMode.AntiAlias;
        g.InterpolationMode  = InterpolationMode.HighQualityBicubic;
        g.PixelOffsetMode    = PixelOffsetMode.HighQuality;

        var panel = (Panel)sender;
        int W = panel.Width, H = panel.Height;

        if (_logoImg != null) {
            // Sombra/glow roxo atras do logo
            using (var p = new Pen(Color.FromArgb(60, C_PRIMARY), 6f))
                g.DrawEllipse(p, 6, 6, W - 12, H - 12);

            // Desenha mantendo aspect ratio
            float scale = Math.Min((float)(W - 8) / _logoImg.Width,
                                   (float)(H - 8) / _logoImg.Height);
            int   iw    = (int)(_logoImg.Width  * scale);
            int   ih    = (int)(_logoImg.Height * scale);
            int   ix    = (W - iw) / 2;
            int   iy    = (H - ih) / 2;
            g.DrawImage(_logoImg, new Rectangle(ix, iy, iw, ih));
        } else {
            // Fallback: gradiente roxo + V branco (caso o recurso falte)
            using (var b = new LinearGradientBrush(
                    new Rectangle(8, 8, W - 16, H - 16), C_PLIGHT, C_PRIMARY, 135f))
                g.FillEllipse(b, 8, 8, W - 16, H - 16);
            using (var f  = new Font("Segoe UI", H * 0.36f, FontStyle.Bold))
            using (var sf = new StringFormat {
                    Alignment = StringAlignment.Center,
                    LineAlignment = StringAlignment.Center })
            using (var b = new SolidBrush(Color.White))
                g.DrawString("V", f, b, new RectangleF(0, 0, W, H), sf);
        }
    }

    void DrawShimmer(object sender, PaintEventArgs e) {
        var g = e.Graphics;
        g.Clear(C_PRIMARY);
        if (_fill.Width < 10) return;
        int x = _shimX - 30;
        var rect = new Rectangle(x, 0, 60, _fill.Height);
        using (var brush = new LinearGradientBrush(
                new Point(x, 0), new Point(x + 60, 0),
                Color.Transparent, Color.Transparent)) {
            var blend = new ColorBlend(3);
            blend.Colors    = new[] { Color.Transparent, Color.FromArgb(90, Color.White), Color.Transparent };
            blend.Positions = new[] { 0f, 0.5f, 1f };
            brush.InterpolationColors = blend;
            g.FillRectangle(brush, rect);
        }
    }

    void Upd(int pct, string msg) {
        if (IsDisposed || !IsHandleCreated) return;
        try {
            Invoke((Action)(() => {
                _fill.Width    = (int)(_track.Width * pct / 100.0);
                _lblStatus.Text = msg;
                _lblPct.Text    = pct + "%";
            }));
        } catch {}
    }

    // ── Instalacao em background ───────────────────────────────────────────────
    void DoInstall() {
        try {
            string dest = Path.Combine(
                Environment.GetFolderPath(Environment.SpecialFolder.LocalApplicationData),
                "Vulnix");

            Upd(3, "Criando diretorio...");
            Directory.CreateDirectory(dest);

            // Recurso embutido (.zip do app)
            var asm = Assembly.GetExecutingAssembly();
            string resName = null;
            foreach (var n in asm.GetManifestResourceNames())
                if (n.EndsWith(".zip")) { resName = n; break; }

            if (resName != null) {
                Upd(8, "Instalando arquivos...");
                using (var stm = asm.GetManifestResourceStream(resName))
                using (var zip = new ZipArchive(stm, ZipArchiveMode.Read)) {
                    int total = zip.Entries.Count, done = 0;
                    foreach (var entry in zip.Entries) {
                        string dp = Path.Combine(dest,
                            entry.FullName.Replace('/', Path.DirectorySeparatorChar));
                        if (entry.FullName.EndsWith("/")) {
                            Directory.CreateDirectory(dp);
                        } else {
                            string dd = Path.GetDirectoryName(dp);
                            if (!Directory.Exists(dd)) Directory.CreateDirectory(dd);
                            entry.ExtractToFile(dp, overwrite: true);
                        }
                        Upd(8 + (++done) * 82 / total, "Copiando arquivos...");
                    }
                }
            } else {
                Upd(90, "Nenhum recurso para instalar.");
                Thread.Sleep(1200);
            }

            Upd(93, "Criando atalho na area de trabalho...");
            MakeShortcut(dest);

            Upd(100, "Instalacao concluida!");
            Thread.Sleep(1100);

            // Lanca o app instalado
            string exe = FindExe(dest);
            if (exe != null)
                Process.Start(new ProcessStartInfo(exe) { UseShellExecute = true });

            Invoke((Action)Application.Exit);
        } catch (Exception ex) {
            try {
                Invoke((Action)(() => {
                    MessageBox.Show(this,
                        "Erro durante a instalacao:\n\n" + ex.Message,
                        "Vulnix Setup", MessageBoxButtons.OK, MessageBoxIcon.Error);
                    Application.Exit();
                }));
            } catch {}
        }
    }

    static string FindExe(string dir) {
        if (!Directory.Exists(dir)) return null;
        foreach (var f in Directory.GetFiles(dir, "*.exe")) {
            string n = Path.GetFileName(f).ToLower();
            if (!n.Contains("setup") && !n.Contains("install") && !n.Contains("unins"))
                return f;
        }
        return null;
    }

    static void MakeShortcut(string dir) {
        try {
            string exe = FindExe(dir); if (exe == null) return;
            string lnk = Path.Combine(
                Environment.GetFolderPath(Environment.SpecialFolder.Desktop), "Vulnix.lnk");
            string vbs = "Set s=WScript.CreateObject(\"WScript.Shell\")\n" +
                         "Set l=s.CreateShortcut(\"" + lnk.Replace("\\","\\\\") + "\")\n" +
                         "l.TargetPath=\"" + exe.Replace("\\","\\\\") + "\"\nl.Save";
            string tmp = Path.Combine(Path.GetTempPath(), "vx_lnk.vbs");
            File.WriteAllText(tmp, vbs);
            var p = Process.Start(new ProcessStartInfo(
                "cscript", "//nologo \"" + tmp + "\"") {
                UseShellExecute = false, CreateNoWindow = true });
            if (p != null) p.WaitForExit();
            try { File.Delete(tmp); } catch {}
        } catch {}
    }
}

// Extensao para GraphicsPath.AddRoundedRectangle (nao existe no .NET 4.x)
static class GraphicsPathExt {
    public static void AddRoundedRectangle(
            this System.Drawing.Drawing2D.GraphicsPath path,
            Rectangle bounds, int radius) {
        int d = radius * 2;
        path.AddArc(bounds.Left, bounds.Top, d, d, 180, 90);
        path.AddArc(bounds.Right - d, bounds.Top, d, d, 270, 90);
        path.AddArc(bounds.Right - d, bounds.Bottom - d, d, d, 0, 90);
        path.AddArc(bounds.Left, bounds.Bottom - d, d, d, 90, 90);
        path.CloseFigure();
    }
}
"@

$cs = [IO.Path]::GetTempFileName() -replace '\.tmp$', '.cs'
# UTF-8 COM BOM para que csc.exe leia caracteres unicode (×, ✕) corretamente
$utf8WithBom = New-Object System.Text.UTF8Encoding($true)
[IO.File]::WriteAllText($cs, $src, $utf8WithBom)

# ── 4. Localiza csc.exe ───────────────────────────────────────────────────────
$csc = Get-ChildItem "C:\Windows\Microsoft.NET\Framework*\v4*\csc.exe" |
       Sort-Object FullName -Descending |
       Select-Object -First 1 -ExpandProperty FullName

if (-not $csc) {
    Remove-Item $cs, $zipPath -ErrorAction SilentlyContinue
    throw "csc.exe nao encontrado. .NET Framework 4.x necessario."
}

# ── 5. Compila ────────────────────────────────────────────────────────────────
$cscArgs = @(
    "/nologo",
    "/target:winexe",
    "/optimize+",
    "/out:$Out",
    $cs,
    "/reference:System.Windows.Forms.dll",
    "/reference:System.Drawing.dll",
    "/reference:System.dll",
    "/reference:System.IO.Compression.dll",
    "/reference:System.IO.Compression.FileSystem.dll",
    "/resource:${zipPath},app.zip"
)
if (Test-Path $logo)     { $cscArgs += "/resource:${logo},logo.png" }
if (Test-Path $ico)      { $cscArgs += "/win32icon:$ico" }
if (Test-Path $manifest) { $cscArgs += "/win32manifest:$manifest" }

& $csc @cscArgs
$buildOk = $LASTEXITCODE -eq 0

Remove-Item $cs, $zipPath -ErrorAction SilentlyContinue

# ── 6. Resultado ──────────────────────────────────────────────────────────────
Write-Host ""
if ($buildOk -and (Test-Path $Out)) {
    $sz = [math]::Round((Get-Item $Out).Length / 1MB, 1)
    Write-Host "  [3/3] Instalador gerado com sucesso!" -ForegroundColor Green
    Write-Host "  $Out  ($sz MB)" -ForegroundColor White
} else {
    Write-Host "  [ERRO] Compilacao falhou." -ForegroundColor Red
    exit 1
}
