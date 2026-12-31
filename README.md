# Bank transfer for Paymenter

Bills paid by transfer, without typing them in one by one. By Bloxent, part of Zrzur.

<!-- cover -->
![Bank transfer for Paymenter: bills that notice when the money is there](art/cover.png)
<!-- /cover -->

- **What people see:** your account, the amount and a reference, each with a button to copy it. For euros there is a code to scan with a banking app (EPC, also known as GiroCode).
- **References banks know** (ISO 11649). Two of the digits tell when somebody typed one wrong, so money never lands on the bill of somebody else.
- **Read a statement** as CAMT, MT940 or CSV. When reference, amount and money fit, the bill is paid by itself. Everything else waits for you with the reason beside it, and a hint which bill it may be.
- **Every line counts once**, however often you read the same file.
- **Less or more than the bill?** Less pays a part, and the customer hears how much is open. More becomes credit, or you are told to send it back.
- **"I sent it".** The customer says so with one button, and nothing is turned off for some days. Once for each bill.
- Several accounts, each for the money you choose. Accounts without IBAN too.
- Seven languages, and it looks like your theme. With Bloxent Roost it takes every design.

<!-- pictures -->
## In pictures

### Everything needed for the transfer

Account, amount and reference, each with a button to copy it.

![A bill with the details for a transfer](art/page.webp)

### A statement read by itself

When reference, amount and money fit, the bill is paid. What does not fit waits here, with the reason beside it.

![Lines of a bank statement that wait for a decision](art/lines.webp)

### Read a statement

CAMT, MT940 or CSV. Every line counts once, however often you read the same file.

![The dialog to read a bank statement](art/read.webp)

### Who says the money is on its way

The customer says so with one button, and nothing is turned off for some days.

![The list of announced transfers](art/sent.webp)

### In Arabic and on a phone

<img src="art/arabic.webp" width="66%" alt="The same page in Arabic, from right to left"> <img src="art/phone.webp" width="26%" alt="The same page on a phone">

<!-- /pictures -->

## Put it in

<!-- way -->
The short way is one press on our page [Bloxent](https://github.com/bloxent/paymenter-bloxent), or `blx shop install bank` on the command line. By hand:
<!-- /way -->

1. Unpack the file into `extensions/Gateways/BloxentBank`.
2. In the admin menu under *Gateways* make a new one of the kind **BloxentBank**, and put in your account.
3. Under *Bank, Transfers* press *Read a statement* whenever you like.

Paymenter cancels new orders that are not paid after 7 days. For transfers 14 is better: it is in the settings under cron job.

Tried with Paymenter 1.6.3.

## Good to know

- It does not log in to your bank. You download the statement there and read it in here.
- A CSV needs a line with headings. English, German, Spanish, French and some others are known. Not every bank was tried: if yours is not read, take CAMT, or write to us with the line of headings, never with the rest of the file.
- Dates like 05/01/2027 are read with the day first.
- A bill is never paid by a hint alone, only by its reference or by you.
- Refunds you send from your bank yourself.
- Only money that came in is kept, and the file is not. Names and accounts are deleted 90 days after a line is done.

## Test it

`tests/run.sh <container>` runs all checks in a local Paymenter and undoes everything. Never on a shop with customers.
