# Draft reply to Tim — Metals-API

**Subject:** Metals-API — it fits, and it's connected

---

Hi Tim,

I'm sorry. Another loss on top of everything else is a great deal to carry,
and nothing here is more important than you getting your feet back under you.
Take whatever time you need.

On the payment — please put it out of your mind. It isn't holding anything up
and I'm not waiting on it.

## Metals-API: yes, it works

I went through their documentation and tested against their live service. It
fits what we built, and it's connected — Metals-API is now set up in the
system as a configured provider. When you have a key, it's one field in
**Settings → Pricing** and a **Test Connection** button.

Three things worth knowing before you subscribe:

**There's no free tier.** A new account gets 50 one-time calls to try it. The
cheapest plan is $19.99/month — 2,500 calls, prices refreshed every ten
minutes.

**That cheapest plan is enough.** The system only calls the feed when someone
is actually pricing a piece, and it caches the answer for fifteen minutes. A
normal working month lands in the low hundreds of calls, not thousands. You
don't need the $79.99 plan and you certainly don't need anything above it.

**There was one genuinely dangerous thing in their data, and it's handled.**
Their reply gives gold twice: once as the price ($3,646 an ounce) and once as
its inverse — 0.00048, meaning how much gold a dollar buys. Both are perfectly
valid numbers. If the wrong one is read, gold gets priced at about a hundredth
of a cent per gram, and nothing anywhere looks broken. You'd simply have a
suspiciously cheap ring.

So it's guarded twice. The system reads only the price, never the inverse. And
on top of that it now refuses any live rate more than ten times away from your
own rate table — it falls back to your table instead and says so on the
pricing screen. That guard protects you from any feed, not just this one.

## Alternatives: you can stop searching

Metals-API is good enough. More to the point, the system now treats a metals
feed as a record rather than as code, so changing supplier later is a form,
not a rebuild. You aren't locked in by choosing it.

One note on the second link you sent: goldprice.com is a price *display* site
rather than a data feed, so there's nothing there to connect to. It's useful
reading, though, because it publishes where its own numbers come from —
Metals.dev, which *is* an API. That's a real alternative if Metals-API ever
annoys you on price.

## Something I found that matters more than the API

While testing I compared your rate table against today's actual market:

| Metal | Your table | Market today | Difference |
|---|---|---|---|
| 24k gold | $85.10/g | $117.11/g | 27% low |
| 18k gold | $63.90/g | $87.92/g | 27% low |
| 14k gold | $49.85/g | $68.58/g | 27% low |
| Sterling silver | $0.95/g | $1.30/g | 27% low |
| 950 platinum | $32.05/g | $40.35/g | 21% low |
| Palladium | $35.00/g | $28.74/g | **22% high** |

The gold figures are all low by exactly the same proportion, which tells the
story: the table was built when gold was around $2,650 an ounce. It's $3,646
today. Palladium has gone the other way — it's fallen, so your table now sits
above the market.

**This may be entirely deliberate**, and I don't want to change it on an
assumption. If those numbers are what you *pay* for metal rather than what the
metal is worth, they're correct as they stand and should be left alone. If
they were meant to track the market, they're a long way out of date.

Tell me which, and I'll set the live feed up accordingly. I'd also say plainly
that for antique and estate pieces the metal is often not the main part of the
value — maker, period, condition and stones usually matter more, and those sit
in a different layer that this doesn't touch.

## Stripe test mode

That one's my fault. The guide told you to enter three values from Stripe but
never said where in Stripe to find them. I've rewritten that step with the
exact path to each — including the webhook, which is the fiddly one — and
attached the updated guide. Section 03, step 3.

Short version: turn on the **Test mode** switch at the top right of the Stripe
dashboard first, then **Developers → API keys** for the two keys. Test keys
always have the word `test` in them, so they're easy to tell apart.

No rush on any of this. It'll keep.

Best regards,
Zafar
