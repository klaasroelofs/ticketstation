<#
    Writes Joomla's changelog file for the package from the release notes.

        dist\changelog.xml

    One <changelog> per release-notes\<version>.md, newest first. Joomla shows the entry whose
    version matches in the Changelog column of System > Update > Extensions (through the
    <changelogurl> of the update feed) and of System > Manage > Extensions (through the
    <changelogurl> of the installed pkg_ticketstation.xml). Both point at the copy attached to
    the latest GitHub release, so it holds every version.

    Joomla sorts the items into fixed kinds (New, Changed, Fixed, ...). A ### heading that names a
    kind (New, Fixed, Improved, Changed, Removed, Security, Translations) sets it for its items;
    "Check before you update" becomes a note. Under a topic heading (Box Office, Seat plan, ...)
    each item is a fix when it says so, a change when it changes something that existed
    ("no longer", "now", "shorter", ...), and otherwise new. An item that starts with a bold
    sentence is given as that sentence, with the topic in front of it.

    Usage:  powershell -ExecutionPolicy Bypass -File build\changelog.ps1
#>
param(
    [string] $RepoRoot = (Join-Path $PSScriptRoot '..'),
    [string] $OutFile
)

$ErrorActionPreference = 'Stop'
$RepoRoot = (Resolve-Path $RepoRoot).Path
if (-not $OutFile) { $OutFile = Join-Path $RepoRoot 'dist\changelog.xml' }

# The kind a ### heading stands for, or $null for a topic heading.
function Get-HeadingKind([string] $heading) {
    switch -Regex ($heading) {
        '^check before you update'                   { return 'note' }
        '^(new|added|new features?)$'                { return 'addition' }
        '^(fixed|fixes|bug ?fixes)$'                 { return 'fix' }
        '^(improved|improvements|changed|changes)$'  { return 'change' }
        '^documentation$'                            { return 'change' }
        '^removed$'                                  { return 'remove' }
        '^security$'                                 { return 'security' }
        '^(translations?|languages?)$'               { return 'language' }
    }
    return $null
}

# The kind of an item under a topic heading.
function Get-ItemKind([string] $text) {
    if ($text -match '(?i)\b(fix|fixed|fixes|bug|works again|again works)\b') { return 'fix' }
    if ($text -match '(?i)\b(no longer|now|shorter|longer|renamed|moved|instead|simply)\b') { return 'change' }
    return 'addition'
}

# Markdown subset of the release notes to plain text.
function ConvertTo-PlainText([string] $text) {
    $text = $text -replace '\[([^\]]+)\]\([^)]+\)', '$1'
    $text = $text -replace '\*\*([^*]+)\*\*', '$1'
    $text = $text -replace '(?<![\w*])\*([^*]+)\*(?![\w*])', '$1'
    $text = $text -replace '`([^`]+)`', '$1'
    return $text.Trim()
}

# The items of one notes file: kind and text.
function Get-NotesItems([string] $path) {
    $items   = New-Object System.Collections.Generic.List[object]
    $section = ''      # "check" under ## Check before you update, else ""
    $topic   = $null   # the ### heading
    $kind    = $null   # the kind the heading sets, $null for a topic
    $current = $null   # the item or paragraph being read

    $flush = {
        if ($null -ne $current) {
            $raw = $current.Text.Trim()
            if ($raw -ne '') {
                $k = $current.Kind
                # An item that starts with a bold sentence is given as that sentence.
                $lead = if ($raw -match '^\*\*(.+?)\*\*') { $Matches[1] } else { $raw }
                if (-not $k) { $k = Get-ItemKind $lead }
                $text = ConvertTo-PlainText $(if ($k -eq 'note') { $raw } else { $lead })
                $text = $text.TrimEnd(':', ',', ';')
                if ($current.Topic -and $k -ne 'note') { $text = "$($current.Topic): $text" }
                $items.Add([pscustomobject] @{ Kind = $k; Text = $text })
            }
        }
        Set-Variable -Name current -Value $null -Scope 1
    }

    foreach ($line in [System.IO.File]::ReadAllLines($path)) {
        if ($line -match '^##\s+(.+)$' -and $line -notmatch '^###') {
            & $flush
            $section = if ($Matches[1] -match '(?i)^check before you update') { 'check' } else { '' }
            $topic = $null
            $kind  = if ($section -eq 'check') { 'note' } else { $null }
            continue
        }
        if ($line -match '^###\s+(.+)$') {
            & $flush
            $heading = $Matches[1].Trim()
            $hk = Get-HeadingKind $heading.ToLower()
            if ($section -eq 'check') { $kind = 'note'; $topic = $null }
            elseif ($hk) { $kind = $hk; $topic = $null }
            else { $kind = $null; $topic = ConvertTo-PlainText $heading }
            continue
        }
        if ($line -match '^- (.*)$') {
            & $flush
            $current = [pscustomobject] @{ Kind = $kind; Topic = $topic; Text = $Matches[1] }
            continue
        }
        if ($line.Trim() -eq '') {
            # A blank line ends a paragraph, but not a list item (its sub-items may follow).
            if ($null -ne $current -and $current.PSObject.Properties['Para']) { & $flush }
            continue
        }
        if ($line -match '^\s+- ') {
            continue   # sub-items stay out; the item itself says enough
        }
        if ($null -ne $current) {
            $current.Text += ' ' + $line.Trim()
        } else {
            # A paragraph: only kept under Check before you update.
            if ($kind -eq 'note') {
                $current = [pscustomobject] @{ Kind = 'note'; Topic = $null; Text = $line.Trim(); Para = $true }
            }
        }
    }
    & $flush
    return $items
}

$order = 'security', 'fix', 'language', 'addition', 'change', 'remove', 'note'
$esc   = { param($t) [System.Security.SecurityElement]::Escape($t) }

$files = Get-ChildItem -LiteralPath (Join-Path $RepoRoot 'release-notes') -Filter '*.md' |
    Where-Object { $_.BaseName -match '^\d+\.\d+\.\d+$' } |
    Sort-Object { [version] $_.BaseName } -Descending

$xml = New-Object System.Text.StringBuilder
[void] $xml.AppendLine('<?xml version="1.0" encoding="utf-8"?>')
[void] $xml.AppendLine('<changelogs>')
foreach ($file in $files) {
    $items = Get-NotesItems $file.FullName
    if ($items.Count -eq 0) { continue }
    [void] $xml.AppendLine('    <changelog>')
    [void] $xml.AppendLine('        <element>pkg_ticketstation</element>')
    [void] $xml.AppendLine('        <type>package</type>')
    [void] $xml.AppendLine("        <version>$($file.BaseName)</version>")
    foreach ($k in $order) {
        $of = @($items | Where-Object { $_.Kind -eq $k })
        if ($of.Count -eq 0) { continue }
        [void] $xml.AppendLine("        <$k>")
        foreach ($item in $of) { [void] $xml.AppendLine("            <item>$(& $esc $item.Text)</item>") }
        [void] $xml.AppendLine("        </$k>")
    }
    [void] $xml.AppendLine('    </changelog>')
}
[void] $xml.AppendLine('</changelogs>')

New-Item -ItemType Directory -Path (Split-Path $OutFile) -Force | Out-Null
[System.IO.File]::WriteAllText($OutFile, $xml.ToString(), (New-Object System.Text.UTF8Encoding $false))
Write-Host "Wrote $OutFile ($($files.Count) versions)"
