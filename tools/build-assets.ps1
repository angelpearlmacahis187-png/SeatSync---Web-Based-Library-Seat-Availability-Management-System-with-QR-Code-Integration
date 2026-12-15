param([string]$BuildDirectory='.local/frontend',[switch]$UseInstalled)
$ErrorActionPreference='Stop'
Push-Location (Join-Path $PSScriptRoot '..')
try {
    $modules=Join-Path $BuildDirectory 'node_modules'
    if (-not $UseInstalled) {
        & npm.cmd install --prefix $BuildDirectory --no-audit --no-fund --ignore-scripts chart.js@4.4.9 html5-qrcode@2.3.8 lucide@0.468.0 tailwindcss@3.4.17
        if ($LASTEXITCODE -ne 0) { throw 'Frontend dependency installation failed' }
    }
    $dest='frontend/public/libraries'
    New-Item -ItemType Directory -Force "$dest/licenses" | Out-Null
    Copy-Item -LiteralPath "$modules/chart.js/dist/chart.umd.js" -Destination "$dest/chart.umd.js"
    Copy-Item -LiteralPath "$modules/lucide/dist/umd/lucide.min.js" -Destination "$dest/lucide.min.js"
    Copy-Item -LiteralPath "$modules/html5-qrcode/html5-qrcode.min.js" -Destination "$dest/html5-qrcode.min.js"
    foreach ($pair in @('chart.js/LICENSE.md','lucide/LICENSE','html5-qrcode/LICENSE','tailwindcss/LICENSE')) {
        $pkg=$pair.Split('/')[0]
        Copy-Item -LiteralPath "$modules/$pair" -Destination "$dest/licenses/$pkg.txt"
    }
    & "$modules/.bin/tailwindcss.cmd" -c tools/tailwind.config.cjs -i tools/tailwind.css -o "$dest/tailwind.css" --minify
    if ($LASTEXITCODE -ne 0) { throw 'Tailwind compilation failed' }
} finally { Pop-Location }
