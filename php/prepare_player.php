<?php

// ============================================================================
// LOAD ACCOUNTS + GLOBAL
// ============================================================================
$accountsFile  = __DIR__ . '/../foundry_cast_api_multiple/accounts.php';
$accountsData  = file_exists($accountsFile) ? require $accountsFile : ['accounts' => []];
$RPC           = "http://127.0.0.1:8545";

// cast() helper with clean output
function cast($cmd) {
    echo "$cmd\n";
    if (preg_match('/^\s*cast\s+send\b/i', $cmd)) {
        exec($cmd . " 2>&1", $out);
        foreach ($out as $line) {
            if (stripos($line, 'status') === 0) return $line;
        }
        return implode("\n", $out);
    }
    return shell_exec($cmd . " 2>&1");
}

// ============================================================================
// LOAD BetHouse DEPLOYED CONTRACTS
// ============================================================================
$contractsFile = __DIR__ . "/bethouse_contracts.php";

if (!file_exists($contractsFile)) {
    die("<b style='color:red'>ERROR:</b> bethouse_contracts.php missing");
}

$C     = require $contractsFile;
$WRAP  = $C['WRAP'];
$PDT   = $C['PDT'];
$POOL  = $C['POOL'];
$BETHOUSE = $C['BETHOUSE']; // NEW — needed for makeBet check

// ============================================================================
// PLAYER SELECTION FORM
// ============================================================================
if (!$_POST):
?>
<form method="POST" style="padding:20px; font-family:Arial; font-size:16px;">
    <h2>Prepare Player for BetHouse</h2>

    <label><b>Select Player</b></label><br>
    <select name="player" required style="padding:6px; width:380px;">
        <?php foreach ($accountsData['accounts'] as $acc): ?>
            <option value="<?= $acc['index'] ?>">
                Player <?= $acc['index'] ?> — <?= $acc['address'] ?>
            </option>
        <?php endforeach; ?>
    </select>

    <br><br>

    <label><b>PDT Amount to Mint & Deposit</b></label><br>
    <input type="number" name="pdt_amount" value="25" min="1" style="padding:6px; width:120px;">
    <span>(20 WRAP needed for bet)</span>

    <br><br>

    <label><b>Also deposit 0.001 ETH?</b></label><br>
    <select name="deposit_eth" style="padding:6px;">
        <option value="yes">Yes (adds +10 WRAP)</option>
        <option value="no" selected>No</option>
    </select>

    <br><br><br>
    <button type="submit" style="padding:10px 25px;">Prepare Player</button>
</form>
<?php
exit;
endif;

// ============================================================================
// POST PROCESSING
// ============================================================================
$playerID   = (int)$_POST['player'];
$pdtAmount  = (int)$_POST['pdt_amount'];
$depositEth = ($_POST['deposit_eth'] === "yes");

$DEPLOYER    = null;
$DEPLOYER_PK = null;
$PLAYER      = null;
$PK          = null;

foreach ($accountsData['accounts'] as $acc) {
    if ($acc['index'] == 0) {
        $DEPLOYER    = $acc['address'];
        $DEPLOYER_PK = $acc['private_key'];
    }
    if ($acc['index'] == $playerID) {
        $PLAYER = $acc['address'];
        $PK     = $acc['private_key'];
    }
}

if (!$PLAYER || !$PK || !$DEPLOYER || !$DEPLOYER_PK) {
    die("<b style='color:red'>ERROR:</b> Missing player or deployer data.");
}

// ============================================================================
// CHECK IF PLAYER ALREADY LOCKED
// ============================================================================
$currentLocked = trim(cast("cast call $POOL \"depositsLocked(address)\" $PLAYER --rpc-url $RPC"));

$isLocked =
    strtolower($currentLocked) === "true" ||
    strtolower($currentLocked) === "0x1" ||
    preg_match('/^0x0+1$/i', $currentLocked);

if ($isLocked) {
    echo "<pre>";
    echo "⚠ Player already locked. No further deposits allowed.\n\n";
    $balHex = trim(cast("cast call $POOL \"balanceOf(address)\" $PLAYER --rpc-url $RPC"));
    echo "Current WRAP Balance: " . hexdec($balHex) . "\n";

    echo "\nChecking ability to bet...\n";
    echo "cast call $POOL \"balanceOf(address)\" $PLAYER --rpc-url $RPC\n";
    echo "cast call $POOL \"depositsLocked(address)\" $PLAYER --rpc-url $RPC\n";

    if (hexdec($balHex) >= 20) {
        echo "\n✔ Player is READY to bet.\n";
    } else {
        echo "\n✖ Player locked but insufficient WRAP.\n";
    }
    echo "</pre>";
    exit;
}

// ============================================================================
// PREPARE PLAYER
// ============================================================================
echo "<pre>";
echo "=== Preparing Player ===\n";
echo "Player:      $PLAYER\n";
echo "Deployer:    $DEPLOYER\n";
echo "WRAP token:  $WRAP\n";
echo "PDT token:   $PDT\n";
echo "Pool:        $POOL\n";
echo "BetHouse:    $BETHOUSE\n\n";

// ============================================================================
// STEP 1 — Mint PDT
// ============================================================================
echo "=== Minting $pdtAmount PDT to player ===\n";
echo cast("cast send $PDT \"mint(address,uint256)\" $PLAYER $pdtAmount --rpc-url $RPC --private-key $DEPLOYER_PK");
echo "\n\n";

// ============================================================================
// STEP 2 — Approve Pool
// ============================================================================
echo "=== Approving POOL ===\n";
echo cast("cast send $PDT \"approve(address,uint256)\" $POOL $pdtAmount --rpc-url $RPC --private-key $PK");
echo "\n\n";

// ============================================================================
// STEP 3 — Deposit PDT
// ============================================================================
echo "=== Depositing PDT into Pool ===\n";
echo cast("cast send $POOL \"deposit(uint256)\" $pdtAmount --rpc-url $RPC --private-key $PK");
echo "\n\n";

// ============================================================================
// STEP 4 — ETH deposit
// ============================================================================
if ($depositEth) {
    echo "=== Depositing 0.001 ETH ===\n";
    echo cast("cast send $POOL \"deposit(uint256)\" 0 --value 0.001ether --rpc-url $RPC --private-key $PK");
    echo "\n\n";
}

// ============================================================================
// STEP 5 — Lock deposits
// ============================================================================
echo "=== Locking Deposits ===\n";
echo cast("cast send $POOL \"lockDeposits()\" --rpc-url $RPC --private-key $PK");
echo "\n\n";

// ============================================================================
// FINAL STATUS
// ============================================================================
echo "=== Final WRAP Balance ===\n";
$balanceHex = trim(cast("cast call $POOL \"balanceOf(address)\" $PLAYER --rpc-url $RPC"));
$balance = hexdec($balanceHex);
echo "$balance WRAP (hex: $balanceHex)\n\n";

echo "=== depositsLocked ===\n";
$lockedHex = trim(cast("cast call $POOL \"depositsLocked(address)\" $PLAYER --rpc-url $RPC"));
echo "$lockedHex\n\n";

$isLocked =
    strtolower($lockedHex) === "true" ||
    strtolower($lockedHex) === "0x1" ||
    preg_match('/^0x0+1$/i', $lockedHex);

// ============================================================================
// STEP 6 — REAL BET CHECK (using player's private key)
// ============================================================================
echo "=== Simulating makeBet() ===\n";
$simulate = cast("cast send $BETHOUSE \"makeBet(address)\" $PLAYER --rpc-url $RPC --private-key $PK");
echo "$simulate\n\n";

echo "=== Player Ready to Bet? ===\n";
if ($balance >= 20 && $isLocked) {
    echo "✔ YES — Player is fully prepared.\n";
} else {
    echo "✖ NO — Requirements not met.\n";
}

echo "</pre>";
