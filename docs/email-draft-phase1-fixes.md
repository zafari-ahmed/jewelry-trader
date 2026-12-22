# Draft reply to Tim — testing feedback

**Subject:** All four fixed, receipts working, and your daughter's account is ready

---

Hi Tim,

Thank you for testing it properly. Reports like this are worth more than
anything I can find on my own, and two of the four you found had been broken
since the day I built them.

Everything below is done and tested. Two items need an answer from you rather
than work from me, and one I've deliberately done differently from how you
asked — I'll explain why.

## The four problems

**1. Receipts — working now, and tested.** You were right, and it wasn't one
fault. It was four, stacked on top of each other, which is why nothing
arrived and nothing looked broken:

- The online checkout never sent a receipt at all. Only the register did, so
  every web customer bought something and heard nothing. That was a plain gap
  in what I built.
- The register sent its receipt while you waited, so a slow mail server would
  have held up the counter, and a failing one could have thrown an error
  after the card was already charged.
- Mail had never been switched on for the server.
- And underneath all that, the receipt itself could not be built. The
  template was written one way and the code expected another, so every single
  send would have failed — even with the mail account working perfectly.

That last one is the reason I want to flag this rather than just say "fixed".
Had we only set up the mail account, you would have tested it, seen a plain
test message arrive, assumed receipts worked, and still had customers getting
nothing. I found it by sending a real receipt instead of a test message.

All four are fixed. There is now one receipt path shared by the shop and the
register, it sends in the background so nobody waits on it, and a mail
problem can no longer interfere with a sale that is already paid for. A real
receipt has been sent end to end and arrived correctly.

**On text messages:** I haven't built that. Sending texts needs a separate
service, an account and a cost per message (usually about a cent each). Tell
me if you want it and I'll price it properly — I didn't want to sign you up
to a monthly bill you hadn't agreed to.

**2. "Add Photo" doesn't respond.** Found it, and it was the worst of the
four. The system was quietly insisting on a title before it would accept a
photograph — but the whole workflow is built to photograph a piece first and
describe it afterwards, so the message appeared on a part of the screen you
weren't looking at. The button genuinely did nothing and told you nothing.

You can now photograph a piece before typing a single word. The required
fields are still enforced — an incomplete item still can't be submitted for
review — but they're checked at the point they matter instead of blocking you
at the start.

**3. Wording.** "Bag" is now "Cart" everywhere — the button, the header, the
page title and the web address.

**4. The connection error.** I can't reproduce this one, and I want to be
straight with you about why: the internet connection I'm working from blocks
outside websites, so my test tells us nothing about your server.

That said, the symptom is informative. A *timeout* plus a "blocked" message
usually isn't a broken website — it's security software or an internet
provider blocking the address, which commonly happens to a new web address on
a shared server. If you can, ask one of the people who saw it whether they
were on an office or school network, and whether it works on their phone with
wifi switched off. That will tell us in a minute whether it's your site or
their network.

## Addresses and shipping

All three things you noticed were correct, and all three are fixed.

- You can now see every customer's address, in their record and beside their
  order.
- You can edit it.
- Customers can now correct their own, which they couldn't before.
- There's a **Print shipping label** link on any web order with an address. It
  prints on standard 4×6 label stock.

One honest limitation: that label is an address label, not postage. It has no
tracking number and buys no service — you still buy postage from your carrier
and the label goes under it. Printing something that *looks* like postage but
isn't would get refused at the counter, which would be worse than useless.

If you want real postage — buying and printing USPS or UPS labels with
tracking from inside the system — that's a proper piece of work and needs a
carrier account. Tell me which carrier you use and I'll quote it.

**One thing for you to fill in:** the label's return address comes from your
location record, and those don't have street addresses yet. Settings →
Locations, five minutes.

## Your daughter's access — and something that was missing

This one was my omission. The system has had six staff roles since I built
the security module, and **no screen anywhere to actually put a person in
one**. The only account that could exist was yours. I'd flagged it to myself
and never finished it; you hit it the first time you needed it.

There's now a **Staff** page. You can add someone, give them a role and a
location, set their first password, and retire them later without deleting
their history.

For your daughter, choose the **Sales Staff** role. That gives her the
register, lets her create and edit inventory subject to your approval, and
lets her see her own commission. It does not give her settings, pricing
control, other people's commission figures, or the ability to approve her own
work.

Two deliberate restrictions: you can't remove your own access by accident,
and nobody but a Super Admin can create another Super Admin.

A note on "salesperson storefront" — if you meant her own separate shop page
with her own stock, that's one of the Phase 2 items and still switched off. If
you meant access to the system so she can help test, the Sales Staff role is
exactly that and she can start today.

## Time zone

Fixed, and it was a real bug rather than a setting. The time zone option
existed but nothing in the system was reading it, so everything was showing
in UTC — which is why an afternoon sale could appear on the next day's
figures. The whole system now runs on Pacific time.

## Bracelets and cufflinks

I haven't removed Bracelets, and I'd like to check what you meant before
anyone does.

Bracelets is a full category with its own required fields and stock recorded
against it. Cufflinks existed in your rate tables but wasn't a category at
all. Removing one and adding the other are quite different things, and
deleting a category with items in it isn't something I want to do on a guess.

So I've done something better: **you can now manage categories yourself**, in
Settings → Field Rules. Cufflinks is already added. If you want Bracelets
gone, "Retire" removes it from every dropdown while keeping any piece already
catalogued under it — nothing is lost, and you can bring it back.

That's how it should have been from the start.

## Commission and independent contractors

I've built the record-keeping: each person's commission agreement now records
whether they're an employee or an independent contractor, who decided that
and on what basis, and your payroll export carries the right tax form for
each — W-2 or 1099-NEC — matched to the agreement that was in force when the
commission was actually earned.

**But I have to be straight with you about the part the software can't do.**

Classifying someone as a contractor isn't a setting; it's a legal
determination, and in California it's a strict one. The ABC test starts by
assuming a worker is an employee, and to treat them otherwise you have to
establish all three of: they're genuinely free from your control over how the
work is done; the work is *outside the usual course of your business*; and
they're independently established in that trade.

A salesperson selling your stock, in your shop, to your customers, on your
hours, fails that middle test before you even reach the other two. Getting
this wrong means back taxes, penalties and interest, and in California it can
reach you personally rather than just the business.

So the system defaults everyone to employee, and will record a contractor
only when you tell it to. Please run the actual classification past your
accountant before we set anyone that way. If they say yes, it's thirty
seconds of work. If they say no, that conversation just saved you a great
deal of money.

Separately: California also requires commission agreements to be in writing
(Labor Code §2751), and that applies to contractors too. The system already
stores the written terms alongside each person's plan.

## One thing I found that you did not report

Sending that first real receipt turned up something else, and it is worth
knowing about because you would have met it at the counter rather than on a
screen.

At least one of your completed orders has no payment timestamp recorded
against it. The visible symptom was trivial — the receipt printed the shop
name and then a stray comma where the date should have been. The real
consequence is not trivial: the system decides whether something is still
inside the returns window by looking at that timestamp, and an order without
one is treated as outside the window permanently. **It could never have been
returned or exchanged, however recently it was sold.**

I have fixed the receipt, and there is now a repair that fills in the missing
timestamp from the payment that settled the order — the actual moment of
sale, which is the correct point for a returns window to run from. Every
repair is recorded in the audit log.

I will be straight with you: I do not yet know why the timestamp was missing,
because the code that marks an order paid has always written one. It may be
a single old order from early testing. I would rather tell you that than
claim it is closed.

## Phase 2 — one thing first

There is a single item I would like to close before we start, and it is the
one that matters most of all of them.

**No card payment has ever gone through Stripe.** Every sale in the system so
far has been cash. The card path is written and tested against our own test
suite, but it has never once spoken to a real Stripe account — and that is
the part of the system that takes your money.

What I need is your Stripe account connected with **test mode on**. Then I run
a card sale, a refund and a split payment end to end against it, and we both
watch them appear in your Stripe dashboard. That is maybe half an hour,
most of it you pasting three keys into Settings → Payments.

I am not asking for live keys and nothing touches real money. Test mode uses
Stripe's own test card numbers, and the system refuses to run the
verification at all unless test mode is on — I built that guard in
deliberately so it can never be pointed at live keys by accident.

Once a test card goes through, Phase 1 is genuinely finished rather than
mostly finished, and Phase 2 starts on something we have both seen work.

Receipts came off this list while I was writing it — they now work and have
been tested end to end.

## Payment

Please don't worry about it. After the holidays is completely fine, and
nothing is waiting on it.

Best regards,
Zafar

---

### What I need back from you

1. **Bracelets** — retire it, or keep it? You can do this yourself in
   Settings → Field Rules, and I would rather you decided than I guessed.
2. **Text receipts** — worth the per-message cost, or leave it?
3. **Shipping labels** — is the address label enough, or do you want real
   carrier postage with tracking? If so, which carrier do you use?
4. **The connection error** — if you can ask one of the people who saw it:
   were they on an office or school network, and does it work on their phone
   with wifi switched off? That answers it in a minute.
5. **Your accountant on the contractor question**, before anyone is set that
   way in the system.
6. **Your Stripe test keys**, so we can prove the card path works.

One housekeeping note: your location records have no street addresses yet, so
the return address on a shipping label is blank apart from the company name.
Settings → Locations, five minutes.
