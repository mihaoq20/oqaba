$base = 'http://127.0.0.1:8091'
$script:failures = 0

function Assert([bool]$c, [string]$m) { if ($c) { Write-Output "PASS  $m" } else { Write-Output "FAIL  $m"; $script:failures++ } }

# Data call (2xx with body). Uses Invoke-RestMethod (correctly form-encodes hashtable
# bodies in this PowerShell 7.x). 204/no-content returns $null without throwing.
function Api {
    param([string]$Method, [string]$Path, [hashtable]$Headers = $null, [object]$Body = $null)
    $x = @{ Method = $Method; Uri = ($base + $Path) }
    if ($Headers) { $x.Headers = $Headers }
    if ($null -ne $Body) { $x.Body = $Body }
    return Invoke-RestMethod @x
}

# GET with a retry-on-transient-401 guard (the single-threaded `artisan serve`
# occasionally drops the auth on a reused connection right after a burst).
function GetData {
    param([string]$Path, [hashtable]$Headers = $null)
    $i = 0
    while ($true) {
        try {
            if ($Headers) { return Invoke-RestMethod ($base + $Path) -Headers $Headers }
            else { return Invoke-RestMethod ($base + $Path) }
        }
        catch {
            if ($_.Exception.Response -and [int]$_.Exception.Response.StatusCode -eq 401 -and $i -lt 3) { $i++; Start-Sleep -Milliseconds 150; continue }
            throw
        }
    }
}

# True if the call returns 2xx (used for the no-content 204 endpoints).
function ApiOk {
    param([string]$Method, [string]$Path, [hashtable]$Headers = $null, [object]$Body = $null)
    try { $null = Api -Method $Method -Path $Path -Headers $Headers -Body $Body; return $true } catch { return $false }
}

# Numeric HTTP status (200 for any 2xx; the real code for 4xx/5xx).
function ApiCode {
    param([string]$Path, [hashtable]$Headers = $null)
    try {
        if ($Headers) { $null = Invoke-RestMethod ($base + $Path) -Headers $Headers }
        else { $null = Invoke-RestMethod ($base + $Path) }
        return 200
    }
    catch { if ($_.Exception.Response) { return [int]$_.Exception.Response.StatusCode } else { return 0 } }
}

# 1. register
$myEmail = "smoke$([guid]::NewGuid().ToString('N').Substring(0,8))@t.com"
$r = Api 'POST' '/api/auth/register' $null @{name='S';email=$myEmail;phone='0111111111';password='Passw0rd!';password_confirmation='Passw0rd!'}
Assert ($r.data.token -and $r.data.user.id) 'register -> token + user'
$hdr = @{ Authorization = "Bearer $($r.data.token)" }

# 2. me
Assert ((GetData '/api/auth/me' $hdr).data.name -eq 'S') 'GET me -> name'

# 3. products list
$prods = GetData '/api/products'
Assert ($prods.data.Count -ge 1) 'GET products -> at least 1'
$prodId = $prods.data[0].id

# 4. product detail
Assert ((GetData "/api/products/$prodId").data.id -eq $prodId) 'GET product detail'

# 5. cart add
$cart = Api 'POST' '/api/cart' $hdr @{product_id=$prodId;quantity=2}
$lineId = $cart.data.items[0].id
Assert ($cart.data.total_quantity -eq 2) 'POST cart -> qty 2'

# 6. cart update
Assert ((Api 'PATCH' "/api/cart/$lineId" $hdr @{quantity=5}).data.total_quantity -eq 5) 'PATCH cart qty -> 5'

# 7. cart delete
Assert ((Api 'DELETE' "/api/cart/$lineId" $hdr $null).data.items.Count -eq 0) 'DELETE cart item -> empty'

# 8. re-add then checkout
$null = Api 'POST' '/api/cart' $hdr @{product_id=$prodId;quantity=1}
$co = Api 'POST' '/api/checkout' $hdr @{shipping_address='St 1';shipping_phone='012';payment_method='cash'}
$oid = $co.data.id
Assert ($co.data.order_number -and $co.data.items.Count -eq 1) 'POST checkout -> order + 1 item'

# 9. order detail
Assert ((GetData "/api/orders/$oid" $hdr).data.id -eq $oid) 'GET order detail'

# 10. orders list
Assert ((GetData '/api/orders' $hdr).data.Count -ge 1) 'GET orders list -> at least 1'

# 11. profile (email is a string -> compare, don't cast, so [bool] binding works)
Assert ((GetData '/api/profile' $hdr).data.email -eq $myEmail) 'GET profile -> email'

# 12. profile update (name + email both required by UpdateProfileRequest)
Assert ((Api 'PATCH' '/api/profile' $hdr @{name='S2';email=$myEmail}).data.name -eq 'S2') 'PATCH profile -> name updated'

# 13. referral (A then B with A's code)
$regA = Api 'POST' '/api/auth/register' $null @{name='RA';email="ra$([guid]::NewGuid().ToString('N').Substring(0,8))@t.com";phone='0122222222';password='Passw0rd!';password_confirmation='Passw0rd!'}
$hdrA = @{ Authorization = "Bearer $($regA.data.token)" }
$codeA = (GetData '/api/referral' $hdrA).data.code
Assert ([string]$codeA -ne '') 'GET referral -> code'
$null = Api 'POST' '/api/auth/register' $null @{name='RB';email="rb$([guid]::NewGuid().ToString('N').Substring(0,8))@t.com";phone='0133333333';password='Passw0rd!';password_confirmation='Passw0rd!';ref=$codeA}
Assert ((GetData '/api/referral' $hdrA).data.stats.total_referred -ge 1) 'referrer sees >= 1 referred'

# 14. logout (204, no content)
Assert (ApiOk 'POST' '/api/auth/logout' $hdr $null) 'POST logout -> 2xx (204)'

# 15. me after logout (401)
Assert ((ApiCode '/api/auth/me' $hdr) -eq 401) 'me after logout -> 401'

# cleanup: delete account A (204, no content)
Assert (ApiOk 'DELETE' '/api/profile' $hdrA @{password='Passw0rd!'}) 'DELETE profile A -> 2xx (204)'

Write-Output ''
Write-Output "RESULT: $($script:failures) failure(s)"
if ($script:failures -gt 0) { exit 1 } else { Write-Output 'ALL PASSED' }