# Add session_set_cookie_params to all API PHP files that use session_start
$apiFiles = Get-ChildItem -Path 'api' -Filter '*.php'

foreach ($file in $apiFiles) {
    $path = $file.FullName
    $content = [System.IO.File]::ReadAllText($path)

    # Skip auth.php (already fixed) and db.php (no session)
    if ($file.Name -eq 'auth.php' -or $file.Name -eq 'db.php') {
        Write-Host "Skipped: $($file.Name)"
        continue
    }

    # Only process files that have session_start
    if ($content -notmatch 'session_start') {
        Write-Host "No session: $($file.Name)"
        continue
    }

    # Add session_set_cookie_params before session_start if not already there
    if ($content -notmatch 'session_set_cookie_params') {
        $content = $content -replace 'session_start\(\);', "session_set_cookie_params(['path' => '/', 'samesite' => 'Lax']);`nsession_start();"
        [System.IO.File]::WriteAllText($path, $content, [System.Text.UTF8Encoding]::new($false))
        Write-Host "Fixed: $($file.Name)"
    } else {
        Write-Host "Already has it: $($file.Name)"
    }
}

# Redeploy everything to XAMPP htdocs
Write-Host "`nDeploying to XAMPP htdocs..."
$dst = 'C:\xampp\htdocs\SIt-In-Monitoring'
if (Test-Path $dst) { Remove-Item $dst -Recurse -Force }
Copy-Item -Path '.' -Destination $dst -Recurse
Write-Host "Deployed! Open: http://localhost/SIt-In-Monitoring/"
Write-Host "Done."
