---
title: Billing with AI
nav_order: 4
description: Scan receipts and supplier invoices, draft and edit quotes, record payments and detect anomalies with your AI assistant, with a human approval step.
---

# Billing with AI
{: .no_toc }

Enterprise, `mcp` module
{: .label .label-purple }

Once your AI app is connected (Claude, ChatGPT, Copilot…), you hand it the paperwork and approve what it enters. Some examples follow.

1. TOC
{:toc}

## Scan receipts and supplier invoices

Drop photos, screenshots or PDFs into the conversation and pick the **scan_expense** prompt (or just ask). For each document, the AI:

1. reads the supplier, reference, date, due date, amount before tax and VAT rate;
2. finds the supplier, or creates it;
3. checks that the expense isn't already there (same supplier and reference, or same amount within a week);
4. creates the expense.

The expenses show up in the admin under **AI · to review**. Open one, compare it with the document and click Approve. Attach the receipt photo in the admin.

## Draft a quote from an email

Paste a client's email or brief and ask for a quote, or use **scan_to_document** or **draft_quote**. The AI finds or proposes the client, then picks lines from your products and services. It prices them from your price list and similar past quotes, and creates the quote with its lines. The total is computed from the lines.

A quote with pending AI changes cannot be sent. Review it, adjust it if needed, approve it, then send it as usual: PDF, or an email with a signed link.

## Edit a document

"Add two training days to Atlas's last quote and switch it to euros": **edit_document** shows the change, applies it, and the review lists every field before → after, lines included. **Reject** puts everything back.

## Record payments from a bank statement

Give it a statement (screenshot, PDF or CSV) with **record_payments**. It matches each incoming transfer to an open invoice by amount, client and reference, then records the payments. An invoice is marked paid once its payments and credit notes cover its total.

## Invoice the time spent

Ask "invoice the hours of this month", or pick **invoice_time**. The AI lists the billable time that is on no invoice, shows the total per client, and after your OK creates one draft invoice per client with a line per entry.

Without AI, the `billing-pro` module does it in one click: select time entries and press **Invoice the time**, or use the same button on a client. An entry is billed once; deleting the draft invoice frees its time. Time an AI recorded is left out until you approve it.

## Anomalies

The **find_anomalies** tool runs fixed checks on your data, so the AI explains what it finds but never invents a finding. Each finding has a severity and a link to the record in the admin.

| Check | Finds |
|---|---|
| `duplicate_invoice` | same client and amount within 31 days |
| `duplicate_expense` | same supplier and reference, or same amount within 7 days |
| `unusual_amount` | more than 3 times the client's or supplier's median |
| `overdue_invoice`, `overdue_expense` | past their due date and unpaid |
| `numbering_gap` | missing invoice numbers |
| `missing_amount`, `missing_client` | quotes or invoices without an amount or a client |
| `unusual_vat` | VAT rates other than 0, 7, 13 or 19 % |
| `inconsistent_dates` | e.g. due before issued |
| `expense_without_receipt` | expenses with no receipt attached |
| `overpaid_invoice` | payments above the invoice's total |
| `low_stock` | products below their stock alert |
| `stale_deal` | open deals past their expected close |
| `unanswered_quote` | quotes sent over 14 days ago, still valid and not accepted |
| `overdue_task` | tasks past their due date |
| `unbilled_time` | billable time over 30 days old that is on no invoice |
| `late_delivery` | purchase order not fully received after its expected date |
| `stale_review` | AI changes awaiting review for over 7 days |

An agent only gets the checks over resources it may read. The others are listed as skipped. Ask "anything odd this month?" and the AI runs the checks, opens each record to confirm, and proposes fixes. Each fix is a change you review.

## Month review and VAT

**month_review** and **vat_summary** only read. They give you invoiced, paid and unpaid amounts, expenses by category, the margin, quotes won, and VAT collected minus VAT paid by rate, ready for your accountant.

## Why a review step

AI is good at reading documents and making drafts, but it is not accountable for your books. In the suite:

- every agent change is visible;
- nothing reaches a client before you approve it;
- a rejection undoes the change completely.

Your own scripts that use the API token are not reviewed.
