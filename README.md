# Family Fund App (Hostinger Pro · PHP + SQLite)

Shared monthly contribution pool and expenditure tracker for Mother's old age home care, ready to deploy at **`https://www.kagitham.com/familyfund/`** via Hostinger Git deployment or File Manager.

## Features
- **9 Family Contributors**: Padma, Komali, Krishna (Admin), Srinivas, Bharani, Harani, Ramya, Raghu, and Sarigama.
- **₹2,500 GPay / UPI Button**: Pre-filled direct Android Google Pay (`intent://`), iOS Google Pay (`gpay://`), generic UPI (`upi://`), plus an instant scannable UPI QR code & Save QR PNG option.
- **Shared Pool & Expenditure Log**: Stored centrally in SQLite (`data/familyfund.sqlite` — auto-created on first load, zero MySQL setup needed).
- **Admin Controls (Krishna)**: Protected by server-side hashed PIN (`1234` default — change immediately in **Admin Settings**). Record/edit/delete expenditures, undo payments, and update Mother's UPI ID (`malkrigama-3@oksbi` / `9440653533`) or monthly contribution amount anytime.
- **One-Tap WhatsApp Summary**: Share monthly paid/pending status and expenses directly to the family WhatsApp group.

## Deploy on Hostinger Pro via Git (`www.kagitham.com/familyfund`)
1. Open **Hostinger hPanel** → **Websites** → **`kagitham.com`** → **Advanced** → **Git**.
2. Enter your GitHub repository URL and branch (`main`).
3. Set **Install Path** to **`familyfund`** (this deploys into `public_html/familyfund` without touching the rest of `www.kagitham.com`).
4. Click **Create** and then **Deploy**.
5. Open **`https://www.kagitham.com/familyfund/`** in Chrome/Safari on your phone!
   - Optional health check: `https://www.kagitham.com/familyfund/api.php?action=health`
   - Unlock **Admin (Krishna)** with default PIN **`1234`**, go to **Admin Settings**, and set your personal Admin PIN.
