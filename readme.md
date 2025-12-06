
# Mini Polymarket — Local Prediction Market (PHP + Solidity + Foundry)

Mini‑Polymarket is a fully local prediction‑market prototype inspired by **Polymarket**.
It runs entirely on:

- **PHP** (simple admin panel)
- **Solidity** (market manager)
- **Foundry** (`forge` + `cast`)
- **Anvil** (local blockchain)

No frontend frameworks. No servers.  
One PHP file + one Solidity contract = complete prediction market logic.

---

## 🚀 Features

### ✔ YES/NO Market Creation
- Anyone can create a market by paying **2 ETH** (simulated).
- Markets include:
  - **Question**
  - **YES liquidity pool**
  - **NO liquidity pool**
  - **Closed / Resolved state**

### ✔ Automated Market Maker (AMM) — In PHP
We calculate prices for YES and NO using the simple constant‑product formula:

```
price_yes = no_pool / (yes_pool + no_pool)
price_no  = yes_pool / (yes_pool + no_pool)
```

Displayed directly in the PHP dashboard.

### ✔ Buy YES / Buy NO
- Each buy adds **0.1 ETH liquidity**.
- Cast command automatically sends ETH to the contract.

### ✔ Resolve Market
Admins can mark the market as:
- **YES Wins**
- **NO Wins**

### ✔ Account Dropdown + Balance
Switch between Anvil accounts:
- See each account’s **ETH balance**
- Trades execute using the selected account’s private key.

---

## 📂 Project Structure

```
/
├── admin.php                # Main PHP UI + AMM logic + Trades
├── functions.php            # cast() helper for clean CLI calls
├── accounts.php             # All Anvil accounts with PKs
├── polymarket_contracts.php # Filled after deployment
└── script/
    └── DeployPolymarket.s.sol
```

---

## ⚙ Install Dependencies

### 1. Install Foundry
```
curl -L https://foundry.paradigm.xyz | bash
foundryup
```

### 2. Start Anvil
```
anvil
```

Anvil exposes 10 accounts with private keys and 10000 ETH each.

### 3. Install OpenZeppelin
Inside project folder:
```
forge install OpenZeppelin/openzeppelin-contracts
```

---

## 📜 Deploy Contracts

Run:

```
php deploy.php
```

Example output:

```
DEPLOYED_YES_TOKEN 0x95401dc811bb5740090279Ba06cfA8fcF6113778
DEPLOYED_NO_TOKEN  0x998abeb3E57409262aE5b751f60747921B33613E
DEPLOYED_MANAGER   0x70e0bA845a1A0F2DA3359C97E0285013525FFC49
Saved to polymarket_contracts.php
```

---

## 🖥 Using the Admin Panel

Open in browser:

```
http://localhost/admin.php
```

You will see:

- Account dropdown + balance
- Create Market form
- Active markets
- YES/NO liquidity
- Calculated prices
- Buy buttons
- Close / Resolve controls

---

## 🧮 Example Price Calculation

If:

```
YES pool = 1 ETH
NO pool  = 3 ETH
```

Prices:

```
YES = 3 / (1+3) = 0.75
NO  = 1 / (1+3) = 0.25
```

---

## 🔒 Notes / Limitations

- No real AMM curve (this is a simplified demo).
- No stablecoins — ETH is used as collateral.
- No redemption of winning claims.
- No ERC20 tokenized shares (optional future expansion).
- PHP calls `cast` directly — suitable only for local / testing.

---

## 📌 Future Upgrades

| Feature | Status |
|--------|--------|
| ERC20 YES/NO tokens | ⏳ planned |
| Sell positions | ⏳ planned |
| Shares payout extraction | ⏳ planned |
| Rich frontend (React) | ⏳ planned |
| Multiple markets with categories | ⏳ planned |

---

## 📧 Author

Generated fully by **ChatGPT** based on user request.

Enjoy your local Polymarket clone ❤️
