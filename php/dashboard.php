<?php

// ============================================================================
// LOAD accounts + contracts
// ============================================================================
$accountsFile = __DIR__ . '/accounts.php';
$accountsData = file_exists($accountsFile) ? require $accountsFile : ['accounts' => []];

$contractsFile = __DIR__ . "/bethouse_contracts.php";
if (!file_exists($contractsFile)) die("bethouse_contracts.php missing");

$C = require $contractsFile;
$WRAP = $C['WRAP'];
$PDT  = $C['PDT'];
$POOL = $C['POOL'];
$BETHOUSE = $C['BET_HOUSE'];

$RPC = "http://127.0.0.1:8545";

// ============================================================================
// cast helper
// ============================================================================
function cast($cmd) {
    if (preg_match('/^\s*cast\s+send\b/i', $cmd)) {
        exec($cmd . " 2>&1", $out);
        foreach ($out as $line) if (stripos($line, 'status') === 0) return $line;
        return implode("\n", $out);
    }
    return trim(shell_exec($cmd . " 2>&1"));
}

// normalize Solidity bools: true/false or hex
function normBool($x) {
    $x = strtolower(trim($x));
    if ($x === "true") return true;
    if ($x === "false") return false;
    if (str_starts_with($x, "0x")) return hexdec($x) === 1;
    return false;
}

// ============================================================================
// ACTION HANDLING
// ============================================================================
$actionResult = "";

if (!empty($_POST['action'])) {

    $playerIndex = intval($_POST['player']);
    $playerPK = null;
    $PLAYER = null;

    foreach ($accountsData['accounts'] as $acc) {
        if ($acc['index'] == $playerIndex) {
            $PLAYER = $acc['address'];
            $playerPK = $acc['private_key'];
        }
        if ($acc['index'] == 0) {
            $DEPLOYER = $acc['address'];
            $DEPLOYER_PK = $acc['private_key'];
        }
    }

    if (!$PLAYER || !$playerPK) die("Invalid player");

    switch ($_POST['action']) {

        case "prepare":
            $amount = intval($_POST['amount']);
            $addETH = isset($_POST['eth']);

            // Mint PDT
            $actionResult .= cast("cast send $PDT \"mint(address,uint256)\" $PLAYER $amount --rpc-url $RPC --private-key $DEPLOYER_PK") . "\n";

            // Approve
            $actionResult .= cast("cast send $PDT \"approve(address,uint256)\" $POOL $amount --rpc-url $RPC --private-key $playerPK") . "\n";

            // Deposit PDT
            $actionResult .= cast("cast send $POOL \"deposit(uint256)\" $amount --rpc-url $RPC --private-key $playerPK") . "\n";

            // Optional ETH deposit
            if ($addETH) {
                $actionResult .= cast("cast send $POOL \"deposit(uint256)\" 0 --value 0.001ether --rpc-url $RPC --private-key $playerPK") . "\n";
            }

            // Lock deposits
            $actionResult .= cast("cast send $POOL \"lockDeposits()\" --rpc-url $RPC --private-key $playerPK") . "\n";
            break;


        case "bet":
            $actionResult .= "Calling makeBet()...\n";
            $actionResult .= cast("cast send $BETHOUSE \"makeBet(address)\" $PLAYER --rpc-url $RPC --private-key $playerPK") . "\n";
            break;
    }
}


// ============================================================================
// READ DATA FOR DASHBOARD
// ============================================================================
function getData($addr, $WRAP, $PDT, $POOL, $BETHOUSE, $RPC) {
    $eth = cast("cast balance $addr --rpc-url $RPC");

    $wrap = cast("cast call $POOL \"balanceOf(address)\" $addr --rpc-url $RPC");
    $wrapInt = hexdec($wrap);

    $pdt = cast("cast call $PDT \"balanceOf(address)\" $addr --rpc-url $RPC");
    $pdtInt = hexdec($pdt);

    $locked = cast("cast call $POOL \"depositsLocked(address)\" $addr --rpc-url $RPC");
    $lockedBool = normBool($locked);

    $bettor = cast("cast call $BETHOUSE \"isBettor(address)\" $addr --rpc-url $RPC");
    $isBettor = normBool($bettor);

    return [
        'eth' => $eth,
        'wrap' => $wrapInt,
        'pdt' => $pdtInt,
        'locked' => $lockedBool,
        'bettor' => $isBettor
    ];
}

$rows = [];
foreach ($accountsData['accounts'] as $acc) {
    $rows[] = [
        'idx' => $acc['index'],
        'addr' => $acc['address'],
        'pk' => $acc['private_key'],
        'data' => getData($acc['address'], $WRAP, $PDT, $POOL, $BETHOUSE, $RPC)
    ];
}


// ============================================================================
// HTML DASHBOARD
// ============================================================================
?>
<!DOCTYPE html>
<html>
<head>
    <title>BetHouse Dashboard</title>
    <style>
        body { font-family: Arial; padding: 15px; background: #fafafa; }
        table { border-collapse: collapse; width: 100%; margin-top:20px; }
        th, td { 
            border: 1px solid #ccc; 
            padding: 8px; 
            text-align: center; 
        }
        th { background: #eee; }
        .ok { color: green; font-weight: bold; }
        .no { color: red; font-weight: bold; }
        .box { background:white; padding:15px; border-radius:8px; border:1px solid #ddd; margin-top:20px; }
        pre { background:#222; color:#0f0; padding:10px; font-size:14px; }
    </style>
</head>
<body>

<h1>BetHouse Dashboard</h1>

<p><b>POOL:</b> <?= $POOL ?><br>
<b>BetHouse:</b> <?= $BETHOUSE ?></p>

<!-- ====================== ACTION RESULT ====================== -->
<?php if ($actionResult): ?>
<div class="box">
    <h3>Last Action Output</h3>
    <pre><?= htmlspecialchars($actionResult) ?></pre>
</div>
<?php endif; ?>

<!-- ====================== PREPARE PLAYER ====================== -->
<div class="box">
    <h3>Prepare Player</h3>
    <form method="POST">
        <label>Player:</label>
        <select name="player">
            <?php foreach ($accountsData['accounts'] as $acc): ?>
                <option value="<?= $acc['index'] ?>">Player <?= $acc['index'] ?> — <?= $acc['address'] ?></option>
            <?php endforeach; ?>
        </select>

        <label>PDT Amount:</label>
        <input type="number" name="amount" value="25">

        <label><input type="checkbox" name="eth"> Add 0.001 ETH</label>

        <input type="hidden" name="action" value="prepare">
        <button>Prepare</button>
    </form>
</div>

<!-- ====================== PLACE BET ====================== -->
<div class="box">
    <h3>Place Bet</h3>
    <form method="POST">
        <label>Player:</label>
        <select name="player">
            <?php foreach ($accountsData['accounts'] as $acc): ?>
                <option value="<?= $acc['index'] ?>">Player <?= $acc['index'] ?> — <?= $acc['address'] ?></option>
            <?php endforeach; ?>
        </select>

        <input type="hidden" name="action" value="bet">
        <button>Make Bet</button>
    </form>
</div>

<!-- ====================== DASHBOARD TABLE ====================== -->
<h2>Player Overview</h2>
<table>
    <tr>
        <th>#</th><th>Address</th><th>ETH</th><th>WRAP</th><th>PDT</th><th>Locked?</th><th>Bettor?</th>
    </tr>
    <?php foreach ($rows as $r): ?>
    <tr>
        <td><?= $r['idx'] ?></td>
        <td style="font-size:12px"><?= $r['addr'] ?></td>
        <td><?= $r['data']['eth'] ?></td>
        <td><?= $r['data']['wrap'] ?></td>
        <td><?= $r['data']['pdt'] ?></td>
        <td><?= $r['data']['locked'] ? "<span class='ok'>YES</span>" : "<span class='no'>NO</span>" ?></td>
        <td><?= $r['data']['bettor'] ? "<span class='ok'>YES</span>" : "<span class='no'>NO</span>" ?></td>
    </tr>
    <?php endforeach; ?>
</table>

</body>
</html>
