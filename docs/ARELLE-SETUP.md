# Arelle setup

Install the pinned validator dependency:

```powershell
py -m pip install -r requirements-arelle.txt
```

Set the executable path in `.env` (quote the value if the path contains spaces; use forward slashes):

```dotenv
ARELLE_BINARY="C:/path/to/Scripts/arelleCmdLine.exe"
ARELLE_TIMEOUT=180
```

The Laravel service invokes Arelle with `--file`, `--validate` and a per-file log. A validation is only marked passed when the process exits successfully and the captured log contains no error-level entries. The exact iXBRL file SHA-256 is recorded and packaging is blocked if the file changes after validation.

Use the FRS 102 2026-01-01 entry point for FRS 105 submissions in accordance with the December 2026 Companies House accounts TIS. Keep the taxonomy package locally available for repeatable/offline validation; a successful local Arelle run is not proof of Companies House acceptance.
