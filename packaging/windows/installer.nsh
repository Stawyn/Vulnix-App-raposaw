; packaging/windows/installer.nsh
; Customizacoes do NSIS para o Vulnix.
;
; Eh injetado no template do electron-builder via --config.nsis.include.

; ── Hook: roda apos instalar arquivos ─────────────────────────────────────────
!macro customInstall
  ; Refresh do shell para que o atalho do Desktop apareca imediatamente
  ; (sem precisar de F5 ou logoff).
  System::Call 'shell32::SHChangeNotify(i 0x8000000, i 0, i 0, i 0)'
!macroend
