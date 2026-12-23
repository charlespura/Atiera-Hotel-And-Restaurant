# Senior citizen and PWD discount (CORE1 Hotel, CORE2 Restaurant)

RA 9994 (senior citizens) and RA 10754 (persons with disability) give two things on what the person uses: **no VAT**, and
**20% off the price without VAT**. Staff only enter who the person is; the system does the sums, the journal entry and
the report.

> Ask your accountant to confirm these rules for your hotel before real use, above all how a shared room and a set menu
> are divided, and what counts as personal use (for example alcohol or a large take-out order).

| Layer | File |
|---|---|
| Rules, names, folio lines, report | [SeniorPwdDiscount.php](../app/Core1/Hotel/SeniorPwdDiscount.php) |
| On a restaurant bill | [PosService.php](../app/Core2/Restaurant/PosService.php), [SaleCloser.php](../app/Core2/Restaurant/SaleCloser.php) |
| On a stay | [FrontDeskService.php](../app/Core1/Hotel/FrontDeskService.php), [Folio.php](../app/Core1/Hotel/Folio.php) |
| The form (both pages) | [senior-pwd.tsx](../resources/js/components/erp/senior-pwd.tsx) |
| Report | *FIN → Financial Reports → Senior and PWD sales* |
| Tables | `senior_pwd_guests`, and columns `benefit_*` on `rest_orders`, `hotel_reservations` and `hotel_folio_items` ([migration](../database/migrations/20270113_senior_pwd_discount.sql)) |
| Tests | `tests/Feature/Core1/Hotel/SeniorPwdTest.php`, `tests/Feature/Core2/Restaurant/PosOrderTest.php` |

## How staff use it

- **Restaurant.** Open the bill → **Senior / PWD**. Enter how many guests share the bill, then the name and ID number of
  each senior or PWD. No manager is needed, because it is the law and not a favor.
- **Hotel.** Open the stay at the front desk → **Senior / PWD**. Enter how many guests share the room and who they are.
  Every room night gets the discount, also the nights already on the bill and the ones still to come. For a charge only
  that person used (their own laundry or airport ride), tick **Only the senior/PWD used it** on the folio.
- A restaurant bill charged to the room keeps the discount it got at the POS. It is not discounted twice.
- Taking everyone off the list takes the discount off again.
- **One discount per bill.** A bill cannot have this discount and a manager's discount at the same time. The window says
  so before anything is typed.

## The sums

The bill is divided equally by the guests sharing it, and each senior or PWD gets the discount on their own share.

| | Amount |
|---|---:|
| Table of 4, one senior, dishes with VAT | 2,240.00 |
| The senior's share (2,240 ÷ 4) | 560.00 |
| Share without VAT (560 ÷ 1.12) | 500.00 |
| VAT not charged | − 60.00 |
| 20% of 500 | − 100.00 |
| Service charge: 10% of 1,680, and 10% of the 400 the senior pays | + 208.00 |
| **To pay** | **2,288.00** |

A room works the same way: a ₱3,200 night for two guests with one senior gives a share of 1,600.00, so 171.43 VAT and
285.71 discount come off. The VAT rate and the service charge come from the settings `vat_rate` and `service_charge_rate`.

## In the books

| Event | Debit | Credit |
|---|---|---|
| Discount on a stay | 2200 Output VAT, 4800 Senior citizen and PWD discounts | 1100 |
| Restaurant sale with the discount | Cash/bank or 1100, 4800 (the 20%) | 4100 / 4110 (the senior's share without VAT), 2200 (only the VAT that was charged) |

Account 4800 is a deduction from revenue, so the income statement shows full sales first and then the discount.

## Names and ID numbers

The BIR asks for a record with the name and ID number of each person. The numbers are encrypted with `HR_DATA_KEY`
and shown masked (`•••••9812`). **Without that key the discount cannot be saved**; the page says so.

*FIN → Financial Reports → Senior and PWD sales* lists every bill in a period with the sale without VAT, the VAT not
charged and the 20% discount. **Show the whole ID numbers** shows them in full, and the audit trail records who did it.
