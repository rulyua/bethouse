<?php

include 'functions.php';

$RPC = "http://127.0.0.1:8545";
$accountsFile  = __DIR__ . "/accounts.php";
$contractsFile = __DIR__ . "/bethouse_contracts.php";

$accRaw = require $accountsFile;
$accounts = $accRaw["accounts"]; // correct structure

$contracts = require $contractsFile;
$markets_address = $contracts["MARKETS"];

$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? "https" : "http";
$scriptUrl = $scheme . "://" . $_SERVER['HTTP_HOST'] . strtok($_SERVER['REQUEST_URI'], '?');


// ============================================================================
// HELPER: GET BALANCE IN ETH
// ============================================================================
function getBalanceEth($address, $RPC) {
    $wei = trim(shell_exec("cast balance $address --rpc-url $RPC"));
    if (!$wei || !ctype_digit($wei)) return "0";
    return bcdiv($wei, "1000000000000000000", 6); // 6 decimals ETH
}


// ============================================================================
// ACCOUNT SELECTION
// ============================================================================
$selected = isset($_GET["account"]) ? (int)$_GET["account"] : 0;

if (!isset($accounts[$selected])) {
    $selected = 0;
}

$PRIVATE_KEY = $accounts[$selected]["private_key"];
$SELECTED_ADDRESS = $accounts[$selected]["address"];
$SELECTED_BALANCE = getBalanceEth($SELECTED_ADDRESS, $RPC);


// ============================================================================
// MARKET DECODER
// ============================================================================
function getMarket($id, $markets_address, $RPC) {

    $cmd = "cast call $markets_address "
         . "\"markets(uint256)(string,string,string,uint256,uint256,bool,bool)\" "
         . "$id --rpc-url $RPC";

    $raw = trim(shell_exec($cmd));
    if (!$raw) return null;

    // multiline mode (Foundry v1.32+)
    if (!str_contains($raw, "(")) {
        $lines = array_values(array_filter(
            array_map('trim', explode("\n", $raw)),
            fn($x) => $x !== ""
        ));

        return [
            "question"     => trim($lines[0], '"'),
            "yesLabel"     => trim($lines[1], '"'),
            "noLabel"      => trim($lines[2], '"'),
            "yesVotes"     => (int)$lines[3],
            "noVotes"      => (int)$lines[4],
            "closed"       => $lines[5] === "true",
            "resolvedYes"  => $lines[6] === "true",
        ];
    }

    // tuple fallback
    $inner = trim($raw, "() ");
    $parts = preg_split('/,(?=(?:[^"]*"[^"]*")*[^"]*$)/', $inner);
    $parts = array_map(fn($x) => trim($x, ' "'), $parts);

    return [
        "question"     => $parts[0],
        "yesLabel"     => $parts[1],
        "noLabel"      => $parts[2],
        "yesVotes"     => (int)$parts[3],
        "noVotes"      => (int)$parts[4],
        "closed"       => $parts[5] === "true",
        "resolvedYes"  => $parts[6] === "true",
    ];
}


// ============================================================================
// CREATE MARKET
// ============================================================================
if (($_GET['action'] ?? '') === "create") {

    $q = $_GET["question"];
    $y = "Yes";
    $n = "No";

    cast(
        "cast send $markets_address \"createMarket(string,string,string)\" ".
        "\"$q\" \"$y\" \"$n\" ".
        "--private-key $PRIVATE_KEY --rpc-url $RPC"
    );
}


// ============================================================================
// CLOSE MARKET
// ============================================================================
if (($_GET['action'] ?? '') === "close") {

    $id = (int)$_GET["id"];

    cast(
        "cast send $markets_address \"closeMarket(uint256)\" ".
        "$id --private-key $PRIVATE_KEY --rpc-url $RPC"
    );
}


// ============================================================================
// VOTE YES / NO
// ============================================================================
if (($_GET['action'] ?? '') === "vote") {

    $id = (int)$_GET["id"];
    $side = $_GET["side"]; // yes / no

    $fn = ($side === "yes") ? "voteYes(uint256)" : "voteNo(uint256)";

    cast(
        "cast send $markets_address \"$fn\" $id ".
        "--private-key $PRIVATE_KEY --rpc-url $RPC"
    );
}


// ============================================================================
// RESOLVE YES / NO
// ============================================================================
if (($_GET['action'] ?? '') === "resolve") {

    $id = (int)$_GET["id"];
    $side = $_GET["side"]; // yes / no

    $yesWins = ($side === "yes") ? "true" : "false";

    cast(
        "cast send $markets_address \"resolve(uint256,bool)\" ".
        "$id $yesWins --private-key $PRIVATE_KEY --rpc-url $RPC"
    );
}


// ============================================================================
// LOAD ALL MARKETS
// ============================================================================
$res = trim(
    cast("cast call $markets_address \"marketCount()\" --rpc-url $RPC")
);

$count = hexdec($res);

$markets = [];
for ($i = 0; $i < $count; $i++) {
    $markets[$i] = getMarket($i, $markets_address, $RPC);
}

?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Yes/No Markets Admin</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
</head>

<body class="bg-light">

<div class="container mt-4">


    <!-- ========================================================= -->
    <!-- ACCOUNT DROPDOWN + BALANCE -->
    <!-- ========================================================= -->

    <form method="GET" class="mb-2">
        <label class="form-label fw-bold">Select Account:</label>
        <select name="account" class="form-select" onchange="this.form.submit()">
            <?php foreach ($accounts as $i => $a): ?>
                <option value="<?= $i ?>" <?= $i == $selected ? 'selected' : '' ?>>
                    <?= $i ?> — <?= substr($a["address"], 0, 10) ?>...
                </option>
            <?php endforeach; ?>
        </select>
    </form>

    <div class="mb-4">
        <span class="badge bg-info text-dark fs-6">
            <?= substr($SELECTED_ADDRESS, 0, 10) ?>…  
            Balance: <b><?= $SELECTED_BALANCE ?> ETH</b>
        </span>
    </div>


    <h2 class="mb-4"><a href="<?php echo $scriptUrl ?>">Yes/No Markets</a> (<?= $count ?> total)</h2>


    <!-- ========================================================= -->
    <!-- CREATE MARKET -->
    <!-- ========================================================= -->

    <div class="card mb-4 shadow-sm">
        <div class="card-header bg-dark text-white">➕ Create New Market</div>
        <div class="card-body">

            <form method="GET" class="row g-3">
                <input type="hidden" name="action" value="create">
                <input type="hidden" name="account" value="<?= $selected ?>">

                <div class="col-12">
                    <label class="form-label">Market Question</label>
                    <input type="text" name="question" class="form-control"
                           placeholder="e.g., Will BTC go up?" required>
                </div>

                <div class="col-12 mt-2">
                    <button class="btn btn-success">Create Market</button>
                </div>
            </form>

        </div>
    </div>


    <!-- ========================================================= -->
    <!-- MARKETS TABLE -->
    <!-- ========================================================= -->

    <table class="table table-bordered table-striped shadow-sm">
        <thead class="table-dark">
            <tr>
                <th>ID</th>
                <th>Question</th>
                <th>Votes</th>
                <th>Status</th>
                <th>Actions</th>
            </tr>
        </thead>

        <tbody>
        <?php foreach ($markets as $id => $m): ?>
            <tr>
                <td><?= $id ?></td>

                <td><?= htmlspecialchars($m['question']) ?></td>

                <td>
                    <span class="text-success fw-bold"><?= $m['yesVotes'] ?></span>
                    /
                    <span class="text-danger fw-bold"><?= $m['noVotes'] ?></span>
                </td>

                <td>
                    <?php if ($m['closed']): ?>
                        <span class="badge bg-danger">Closed</span>
                    <?php else: ?>
                        <span class="badge bg-success">Open</span>
                    <?php endif; ?>
                </td>

                <td>

                    <?php if (!$m['closed']): ?>

                        <a href="?action=vote&side=yes&id=<?= $id ?>&account=<?= $selected ?>"
                           class="btn btn-sm btn-success mb-1">👍 Yes</a>

                        <a href="?action=vote&side=no&id=<?= $id ?>&account=<?= $selected ?>"
                           class="btn btn-sm btn-danger mb-1">👎 No</a>

                        <a href="?action=close&id=<?= $id ?>&account=<?= $selected ?>"
                           class="btn btn-sm btn-warning mb-1"
                           onclick="return confirm('Close this market?');">
                           🔒 Close
                        </a>

                    <?php else: ?>

                        <?php if ($m['resolvedYes']): ?>
                            <span class="badge bg-primary">YES Wins</span>

                        <?php else: ?>
                            <span class="badge bg-secondary">
                                <?= ($m['yesVotes'] || $m['noVotes']) ? "NO Wins" : "Unresolved" ?>
                            </span>
                        <?php endif; ?>

                        <?php if ($m['resolvedYes'] === false): ?>
                            <a href="?action=resolve&side=yes&id=<?= $id ?>&account=<?= $selected ?>"
                               class="btn btn-sm btn-outline-primary ms-2 mb-1">✅ Resolve YES</a>

                            <a href="?action=resolve&side=no&id=<?= $id ?>&account=<?= $selected ?>"
                               class="btn btn-sm btn-outline-dark mb-1">❌ Resolve NO</a>
                        <?php endif; ?>

                    <?php endif; ?>

                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>

    </table>


</div>

</body>
</html>
