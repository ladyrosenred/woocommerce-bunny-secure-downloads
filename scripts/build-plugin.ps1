param(
	[string] $OutputPath = (Join-Path (Split-Path -Parent $PSScriptRoot) '..\woocommerce-bunny-secure-downloads.zip')
)

$ErrorActionPreference = 'Stop'

$pluginSource = Split-Path -Parent $PSScriptRoot
$pluginSlug   = 'woocommerce-bunny-secure-downloads'
$mainFile     = "$pluginSlug.php"
$OutputPath   = [System.IO.Path]::GetFullPath($OutputPath)

$packageFiles = @(
	'assets',
	'includes',
	'CHANGELOG.md',
	'index.php',
	'in-spiration-bunny-net-secure-downloads-for-woocommerce.php',
	'LICENSE',
	'readme.txt',
	'uninstall.php',
	$mainFile
)

$sourceFiles = @()
foreach ($relativePath in $packageFiles) {
	$sourcePath = Join-Path $pluginSource $relativePath
	if (-not (Test-Path -LiteralPath $sourcePath)) {
		throw "Missing package source: $relativePath"
	}

	if (Test-Path -LiteralPath $sourcePath -PathType Container) {
		$sourceFiles += Get-ChildItem -LiteralPath $sourcePath -Recurse -File
	} else {
		$sourceFiles += Get-Item -LiteralPath $sourcePath
	}
}

if (Test-Path -LiteralPath $OutputPath) {
	Remove-Item -LiteralPath $OutputPath -Force
}

Add-Type -AssemblyName System.IO.Compression
Add-Type -AssemblyName System.IO.Compression.FileSystem
$archive = [System.IO.Compression.ZipFile]::Open(
	$OutputPath,
	[System.IO.Compression.ZipArchiveMode]::Create
)

try {
	foreach ($sourceFile in $sourceFiles | Sort-Object FullName) {
		$relativePath = $sourceFile.FullName.Substring($pluginSource.Length).TrimStart('\', '/')
		$entryName    = "$pluginSlug/$($relativePath -replace '\\', '/')"

		[System.IO.Compression.ZipFileExtensions]::CreateEntryFromFile(
			$archive,
			$sourceFile.FullName,
			$entryName,
			[System.IO.Compression.CompressionLevel]::Optimal
		) | Out-Null
	}
} finally {
	$archive.Dispose()
}

$archive = [System.IO.Compression.ZipFile]::OpenRead($OutputPath)
try {
	$entries = @($archive.Entries)
	$roots = @(
		$entries |
			ForEach-Object { $_.FullName.Split('/')[0] } |
			Sort-Object -Unique
	)

	if ($roots.Count -ne 1 -or $roots[0] -ne $pluginSlug) {
		throw "Invalid ZIP root. Expected only '$pluginSlug/'."
	}

	$expectedMainEntry = "$pluginSlug/$mainFile"
	if ($entries | Where-Object { $_.FullName.Contains('\') }) {
		throw 'ZIP entry paths must use forward slashes.'
	}
	if ($expectedMainEntry -notin $entries.FullName) {
		throw "Main plugin file is missing from ZIP: $expectedMainEntry"
	}

	$pluginHeaders = @()
	foreach ($entry in $entries | Where-Object { $_.FullName -like '*.php' -and $_.Length -gt 0 }) {
		$reader = [System.IO.StreamReader]::new($entry.Open())
		try {
			if ($reader.ReadToEnd() -match '(?mi)^\s*\*\s*Plugin Name\s*:') {
				$pluginHeaders += $entry.FullName
			}
		} finally {
			$reader.Dispose()
		}
	}

	if ($pluginHeaders.Count -ne 1 -or $pluginHeaders[0] -ne $expectedMainEntry) {
		throw "ZIP must contain exactly one plugin header in $expectedMainEntry."
	}
} finally {
	$archive.Dispose()
}

Write-Host "Package verified: $OutputPath"
Write-Host "Plugin identifier: $pluginSlug/$mainFile"
