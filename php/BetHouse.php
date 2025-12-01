<?php
// ============================================================================
// LOAD ACCOUNTS
// ============================================================================
$accountsFile  = __DIR__ . '/accounts.php';
$accountsData  = file_exists($accountsFile) ? require $accountsFile : ['accounts' => []];
$RPC           = "http://127.0.0.1:8545";

// Handy cast wrapper
function cast($cmd) {
    echo "$cmd\n";
    return shell_exec($cmd . " 2>&1");
}

// ============================================================================
// LOAD ADDRESSES FROM bethouse_contracts.php
// ============================================================================
$contractsFile = __DIR__ . "/bethouse_contracts.php";

if (!file_exists($contractsFile)) {
    die("ERROR: bethouse_contracts.php not found");
}

$C = require $contractsFile;

$betHouseAddr = $C['BET_HOUSE'] ?? null;
$poolAddr     = $C['POOL']      ?? null;

if (!$betHouseAddr || !$poolAddr) {
    die("ERROR: BET_HOUSE or POOL address missing in bethouse_contracts.php");
}


// ============================================================================
// SHOW FORM
// ============================================================================
if (!$_POST):
?>
<form method="POST" style="padding:20px; font-family:Arial; font-size:16px;">
    <h2>BetHouse — Make a Bet</h2>

    <label><b>BetHouse Contract</b></label><br>
    <input type="text" name="bethouse" value="<?= $betHouseAddr ?>" style="width:420px;" readonly><br><br>

    <label><b>Pool Contract</b></label><br>
    <input type="text" name="pool" value="<?= $poolAddr ?>" style="width:420px;" readonly><br><br>

    <label><b>Select Player</b></label><br>
    <select name="player" required style="padding:6px; width:420px;">
        <?php foreach ($accountsData['accounts'] as $acc): ?>
            <option value="<?= $acc['index'] ?>">Player <?= $acc['index'] ?> — <?= $acc['address'] ?></option>
        <?php endforeach; ?>
    </select>

    <br><br>
    <button type="submit" style="padding:10px 25px;">Make Bet</button>
</form>
<?php
exit;
endif;


// ============================================================================
// PROCESS INPUT
// ============================================================================
$betHouse = $_POST['bethouse'];
$pool     = $_POST['pool'];
$playerID = (int)$_POST['player'];

$PLAYER = null;
$PK     = null;

foreach ($accountsData['accounts'] as $acc) {
    if ($acc['index'] == $playerID) {
        $PLAYER = $acc['address'];
        $PK     = $acc['private_key'];
    }
}

if (!$PLAYER || !$PK) {
    die("ERROR: Player not found");
}


// ============================================================================
// EXECUTION STARTS
// ============================================================================
echo "<pre>";
echo "=== Selected ===\nBetHouse: $betHouse\nPool: $pool\nPlayer: $PLAYER\n\n";


// ============================================================================
// CHECK PLAYER STATE (correct hex decoding)
// ============================================================================
echo "=== Checking Player State ===\n";

$balanceHex = trim(cast("cast call $pool \"balanceOf(address)\" $PLAYER --rpc-url $RPC"));
$lockedHex  = trim(cast("cast call $pool \"depositsLocked(address)\" $PLAYER --rpc-url $RPC"));

// Convert balance from hex
$balance = hexdec($balanceHex);

// Normalize depositsLocked boolean from cast output
function normalizeBool($hex) {
    $hex = strtolower(trim($hex));
    if ($hex === "true") return true;
    if ($hex === "false") return false;

    // numeric hex → convert to int
    if (str_starts_with($hex, "0x")) {
        return hexdec($hex) === 1;
    }

    return false;
}

$isLocked = normalizeBool($lockedHex);


echo "Wrapped Token Balance: $balance WRAP (hex: $balanceHex)\n";
echo "Deposits Locked?:     $lockedHex\n\n";


// ============================================================================
// VALIDATION
// ============================================================================
if ($balance < 20) {
    echo "❌ ERROR: Player does not meet BET_PRICE=20 requirement (has $balance WRAP)\n";
    exit;
}

if (!$isLocked) {
    echo "❌ ERROR: Player deposits are NOT locked — cannot place bet\n";
    exit;
}


// ============================================================================
// BEFORE — check bettor status
// ============================================================================
echo "=== Bettor Status BEFORE ===\n";
$before = trim(cast("cast call $betHouse \"isBettor(address)\" $PLAYER --rpc-url $RPC"));
echo "$before\n";


// ============================================================================
// MAKE BET
// ============================================================================
echo "=== Calling makeBet() ===\n";
echo cast("cast send $betHouse \"makeBet(address)\" $PLAYER --rpc-url $RPC --private-key $PK");


// ============================================================================
// AFTER — check bettor status
// ============================================================================
echo "\n=== Bettor Status AFTER ===\n";
$after = trim(cast("cast call $betHouse \"isBettor(address)\" $PLAYER --rpc-url $RPC"));
echo "$after\n";

echo "</pre>";
?>
