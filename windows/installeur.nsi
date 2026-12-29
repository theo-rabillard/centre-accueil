Unicode true
Target amd64-unicode
!include MUI2.nsh
!include x64.nsh
!include WinVer.nsh
!include FileFunc.nsh
!define NOM "Centre d'accueil"
!define CLE "Software\Microsoft\Windows\CurrentVersion\Uninstall\CentreAccueil"
Name "${NOM}"
OutFile "${SORTIE}"
RequestExecutionLevel user
!ifdef RAPIDE ; pour les essais : fichier plus gros mais fabriqué bien plus vite
  SetCompressor zlib
!else
  SetCompressor /SOLID lzma
!endif
BrandingText "${NOM} ${VERSION}"
VIProductVersion "${VERSION}.0"
VIAddVersionKey /LANG=1036 ProductName "${NOM}"
VIAddVersionKey /LANG=1036 FileDescription "Installation de ${NOM}"
VIAddVersionKey /LANG=1036 FileVersion "${VERSION}"
VIAddVersionKey /LANG=1036 LegalCopyright ""
!define MUI_ICON "${ICONE}"
!define MUI_UNICON "${ICONE}"
!define MUI_WELCOMEPAGE_TEXT "Ce programme installe ou met à jour ${NOM} (version ${VERSION}).$\r$\n$\r$\nSi le logiciel est déjà installé, tes données sont sauvegardées puis conservées.$\r$\n$\r$\nVersion de test : n'entre que des données inventées."
!define MUI_FINISHPAGE_TITLE "C'est installé"
!define MUI_FINISHPAGE_TEXT "Le logiciel va s'ouvrir dans ton navigateur. La première fois, tu choisis le nom du centre et ton compte administrateur."
!define MUI_FINISHPAGE_RUN "$INSTDIR\CentreAccueil.exe"
!define MUI_FINISHPAGE_RUN_TEXT "Ouvrir ${NOM}"
!insertmacro MUI_PAGE_WELCOME
!insertmacro MUI_PAGE_INSTFILES
!insertmacro MUI_PAGE_FINISH
!define MUI_UNCONFIRMPAGE_TEXT_TOP "Le logiciel va être retiré. Tes données ne sont pas effacées."
!insertmacro MUI_UNPAGE_CONFIRM
!insertmacro MUI_UNPAGE_INSTFILES
!insertmacro MUI_LANGUAGE "French"
Var Racine
Var Maj ; 1 = lancé par le bouton « Mettre à jour »

Function .onInit
  ${IfNot} ${RunningX64}
  ${OrIfNot} ${AtLeastWin10}
    MessageBox MB_ICONSTOP "Il faut Windows 10 ou 11 en 64 bits." /SD IDOK
    Abort
  ${EndIf}
  ${GetParameters} $0
  ClearErrors
  ${GetOptions} $0 "/MAJ" $1
  ${IfNot} ${Errors}
    StrCpy $Maj 1
  ${EndIf}
  ReadEnvStr $Racine "ProgramData"
  StrCpy $Racine "$Racine\CentreAccueil"
  StrCpy $INSTDIR "$Racine\programme"
FunctionEnd

; Remet l'ancienne version en place, puis arrête l'installation.
Function Echec
  SetOutPath "$Racine"
  ${If} ${FileExists} "$Racine\programme.ancien\*.*"
    RMDir /r "$INSTDIR"
    Rename "$Racine\programme.ancien" "$INSTDIR"
  ${EndIf}
  DetailPrint "$4 Détails : $Racine\journaux"
  ${If} $Maj == 1
    CreateDirectory "$Racine\maj"
    FileOpen $5 "$Racine\maj\echec.txt" w
    FileWrite $5 "$4"
    FileClose $5
    Exec '"$INSTDIR\CentreAccueil.exe" --apres-maj'
  ${EndIf}
  MessageBox MB_ICONSTOP "$4$\r$\nDétails dans : $Racine\journaux" /SD IDOK
  SetErrorLevel 2
  Quit
FunctionEnd

Section
  SetDetailsPrint both
  IfFileExists "$INSTDIR\CentreAccueil.exe" 0 +3
    DetailPrint "Arrêt de la version en cours..."
    ExecWait '"$INSTDIR\CentreAccueil.exe" --arreter' $0
  CreateDirectory "$Racine"
  ; Dossier réservé à ton compte Windows, au système et aux administrateurs
  ReadEnvStr $1 "USERNAME"
  ReadEnvStr $2 "USERDOMAIN"
  nsExec::ExecToLog '"$SYSDIR\icacls.exe" "$Racine" /inheritance:r /grant:r "$2\$1:(OI)(CI)F" "*S-1-5-18:(OI)(CI)F" "*S-1-5-32-544:(OI)(CI)F"'
  Pop $0
  ; L'ancienne version est gardée de côté jusqu'à la réussite
  RMDir /r "$Racine\programme.ancien"
  ${If} ${FileExists} "$INSTDIR\*.*"
    StrCpy $3 0
    ${Do}
      ClearErrors
      Rename "$INSTDIR" "$Racine\programme.ancien"
      ${IfNot} ${Errors}
        ${ExitDo}
      ${EndIf}
      IntOp $3 $3 + 1
      Sleep 500
    ${LoopUntil} $3 >= 40
    ${If} ${Errors}
      StrCpy $4 "L'ancienne version est encore ouverte."
      Call Echec
    ${EndIf}
  ${EndIf}
  SetOutPath "$INSTDIR"
  SetDetailsPrint textonly
  DetailPrint "Copie des fichiers..."
  SetDetailsPrint none
  File /r "${PAQUET}\*.*"
  SetDetailsPrint both
  DetailPrint "Préparation de la base de données (environ une minute)..."
  ExecWait '"$INSTDIR\CentreAccueil.exe" --preparer' $0
  ${If} $0 <> 0
    StrCpy $4 "La préparation de la base a échoué (code $0)."
    Call Echec
  ${EndIf}
  SetOutPath "$INSTDIR"
  CreateShortCut "$DESKTOP\${NOM}.lnk" "$INSTDIR\CentreAccueil.exe"
  CreateDirectory "$SMPROGRAMS\${NOM}"
  CreateShortCut "$SMPROGRAMS\${NOM}\${NOM}.lnk" "$INSTDIR\CentreAccueil.exe"
  CreateShortCut "$SMPROGRAMS\${NOM}\Arrêter ${NOM}.lnk" "$INSTDIR\CentreAccueil.exe" "--arreter"
  CreateShortCut "$SMPROGRAMS\${NOM}\Rouvrir la zone admin.lnk" "$INSTDIR\CentreAccueil.exe" "--ouvrir-admin"
  CreateShortCut "$SMPROGRAMS\${NOM}\Accès de secours admin.lnk" "$INSTDIR\CentreAccueil.exe" "--secours-admin"
  WriteUninstaller "$INSTDIR\desinstaller.exe"
  WriteRegStr HKCU "${CLE}" "DisplayName" "${NOM}"
  WriteRegStr HKCU "${CLE}" "DisplayVersion" "${VERSION}"
  WriteRegStr HKCU "${CLE}" "DisplayIcon" "$INSTDIR\CentreAccueil.exe"
  WriteRegStr HKCU "${CLE}" "UninstallString" '"$INSTDIR\desinstaller.exe"'
  WriteRegDWORD HKCU "${CLE}" "NoModify" 1
  WriteRegDWORD HKCU "${CLE}" "NoRepair" 1
  RMDir /r "$Racine\programme.ancien"
  ${If} $Maj == 1
    Exec '"$INSTDIR\CentreAccueil.exe" --apres-maj'
  ${EndIf}
SectionEnd

Section "Uninstall"
  ExecWait '"$INSTDIR\CentreAccueil.exe" --arreter' $0
  SetOutPath "$TEMP"
  RMDir /r "$INSTDIR\app"
  RMDir /r "$INSTDIR\php"
  RMDir /r "$INSTDIR\mysql"
  RMDir /r "$INSTDIR\licences"
  Delete "$INSTDIR\CentreAccueil.exe"
  Delete "$INSTDIR\desinstaller.exe"
  RMDir "$INSTDIR"
  Delete "$DESKTOP\${NOM}.lnk"
  RMDir /r "$SMPROGRAMS\${NOM}"
  DeleteRegKey HKCU "${CLE}"
SectionEnd
