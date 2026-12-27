# Family Fund App (Hostinger Pro · PHP + SQLite)

Shared monthly contribution pool and expenditure tracker for Mother's old age home care, served at **`/family-fund-app/`** (e.g., `https://www.abhyasahub.com/family-fund-app/`).

## Features
- **9 Family Contributors**: Padma, Komali, Krishna (Admin), Srinivas, Bharani, Harani, Ramya, Raghu, and Sarigama.
- **₹2,500 GPay / UPI Button**: Pre-filled direct Android Google Pay (`intent://`), iOS Google Pay (`gpay://`), generic UPI (`upi://`), plus an instant scannable UPI QR code & Save QR PNG option.
- **Shared Pool & Expenditure Log**: Stored centrally in SQLite (`family-fund-app/data/familyfund.sqlite` — auto-created on first load, zero MySQL setup needed).
- **Admin Controls (Krishna)**: Protected by server-side hashed PIN (`1234` default — change immediately in **Admin Settings**). Record/edit/delete expenditures, undo payments, and update Mother's UPI ID (`malkrigama-3@oksbi` / `9440653533`) or monthly contribution amount anytime.
- **One-Tap WhatsApp Summary**: Share monthly paid/pending status and expenses directly to the family WhatsApp group.

## Deploy on Hostinger Pro via Git
1. Open **Hostinger hPanel** → **Websites** → your domain → **Advanced** → **Git**.
2. Connect `https://github.com/madhusarima/family-fund-app.git` on branch `main` (leave Install Path blank; all app files live cleanly inside `family-fund-app/`).
3. Click **Deploy**.
4. Open **`https://www.abhyasahub.com/family-fund-app/`** on your phone!
   - Health check: `https://www.abhyasahub.com/family-fund-app/api.php?action=health`
   - Unlock **Admin (Krishna)** with default PIN **`1234`**, go to **Admin Settings**, and set your personal Admin PIN.
