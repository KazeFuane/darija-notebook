$ErrorActionPreference = 'Stop'
$version = 'feb88ff23153283c47d83dd677b432fe0cbac15a'
$cache = Join-Path $PSScriptRoot "database/doda-$version"
New-Item -ItemType Directory -Force -Path $cache | Out-Null
$groups = @{
    'syntactic categories' = 'nouns verbs adjectives adverbs prepositions pronouns'
    'semantic categories' = 'animals art clothes colors economy education emotions environment family food health humanbody numbers places plants professions religion sport time'
    'x-tra' = 'utils'
}
$files = @()
foreach ($group in ($groups.Keys | Sort-Object -Descending)) {
    foreach ($name in $groups[$group].Split(' ')) {
        $file = Join-Path $cache "$name.csv"
        if (!(Test-Path -LiteralPath $file)) {
            $url = "https://raw.githubusercontent.com/darija-open-dataset/dataset/$version/$group/$name.csv"
            Invoke-WebRequest -UseBasicParsing -Uri $url -OutFile "$file.part"
            Move-Item -LiteralPath "$file.part" -Destination $file
        }
        $files += $file
    }
}
php (Join-Path $PSScriptRoot 'import.php') $version @files
if ($LASTEXITCODE) { throw 'Vocabulary import failed.' }
