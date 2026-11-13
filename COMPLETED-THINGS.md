# Project ka poora hisaab (Hinglish)

Yeh file aapke liye hai: project kya hai, ab tak kya bana hai, client abhi kya check kar sakta hai, aur aage kya baaki hai.
Last update: **13 November 2026**. English mein detail chahiye toh [COMPLETED_TASKS.md](COMPLETED_TASKS.md) aur [PENDING_TASKS.md](PENDING_TASKS.md) dekhein.

---

## 1. Project ek line mein

Client (USA, personal Coinbase account) ek **AI trading bot** chahta hai jo Coinbase par **BTC options (CALL / PUT)** khud trade kare. Uski original strategy yeh thi:

| Client ka rule | Matlab |
|---|---|
| 97% AI confidence | AI 97% sure ho tabhi trade |
| 10% allocation + compounding | Har trade mein balance ka 10%, profit ke saath size badhta jaaye |
| 3% stop loss | 3% loss hote hi trade band |
| 15 second hold | Trade sirf 15 second ke liye khula rahe |

Abhi sab kuch **paper trading** hai: real market prices, lekin **nakli paisa**. Real money trading Milestone 3 mein hogi, aur tab bhi sirf client ki permission se.

### Yeh app kiske liye hai? Sirf client ke liye (public nahi)
- **Ek owner:** client hi bot chalata hai aur settings badalta hai. Baaki logins sirf **viewer** hain (dekh sakte hain, badal nahi sakte), jaise family ya accountant ke liye.
- **Ek Coinbase account:** client ki apni key, uske apne paise. Kisi aur ka paisa isme kabhi nahi aata.
- **Ek bot:** ek balance, ek settings ka set, ek time par ek trade. Koi public sign-up page nahi hai.
- **Public banana ek alag project hoga.** USA mein doosron ke liye automated trading chalana regulated kaam hai: CFTC/NFA ya SEC registration aur lawyer chahiye. Iske alawa multi-user system, KYC, billing aur zyada security bhi chahiye. Agar client kabhi ise public karna ya bechna chahe, toh naya quote aur legal advice lena hoga. **Bina lawyer ke public mat karna.**
- Client se likhit mein confirm karna hai: *"This app is for your personal use only, with one owner account."*

### Kaunsa AI use ho raha hai? Hamara apna model (koi AI API key nahi)
- Hum ChatGPT, Claude ya Gemini jaisa koi bahar ka AI service **use nahi karte**. Isliye koi AI API key nahi lagti, aur AI ka koi monthly bill nahi hai.
- Hamara AI ek **machine learning model** hai jo **LightGBM** se bana hai (Microsoft ki free, open-source library). Humne isse khud **train kiya** hai, Coinbase ke 2 saal ke BTC data (10.5 lakh minutes) par.
- Model ek file ke roop mein **hamare apne computer / server par** chalta hai. Client ka data kisi AI company ke paas nahi jaata. Code `engine/ml/` mein hai (`train.py` = v1, `train_v2.py` = v2, `train_v3.py` = v3).
- ChatGPT jaise models text ke liye bane hain. Har second ke price numbers ke liye woh slow, mehenge aur sahi tool nahi hain. Trading bots mein normal tareeka apna trained model hi hai.
- **Honest baat:** dashboard par chal raha paper bot abhi **"baseline"** confidence use karta hai, jo ek simple option-pricing formula hai, trained AI nahi. AI v1 / v2 sirf research ke liye train hue the, aur unme profit ka edge nahi mila, isliye unhe bot mein nahi joda. Jab koi model (jaise v3, order-book data par) achha result dega, tab use bot mein lagayenge. Yeh Milestone 2 ka kaam hai.
- **Bot ko sirf Coinbase ki keys chahiye:** market prices ke liye koi key nahi (public data); client ki **View-only** key balance aur fee ke liye; Milestone 3 mein **View + Trade** key asli orders ke liye. Withdraw permission kabhi nahi.

Client pooche "kaunsa AI?" toh yeh bhejo:
> We built and trained our own machine-learning model (LightGBM) on 2 years of Coinbase BTC data. It runs on our own server, so no third-party AI service sees your data and there is no AI subscription cost.

---

## 2. Sabse important baat (client ko yeh samajh aana chahiye)

Humne data se **honestly prove kiya** ki client ki original strategy profit nahi de sakti:

1. **BTC options bahut mehenge hain.** Buy aur sell price ka gap (spread) average **3.21%** hai, jabki stop loss 3% hai. Matlab trade khulte hi stop loss ke paas pahunch jaata hai.
2. **Holding-time study:** 1,056 nakli trades (15 sec se 15 min tak). **Ek bhi trade profit mein nahi**; average **−11.6%** per trade.
3. **BTC Perp (futures)** Coinbase par client ke account mein available hai, aur options se **~100 guna sasta** hai (0.11% per round trip). Isliye humne yeh doosra raasta bhi test kiya.
4. **AI models:** 2 saal ke BTC data par 2 AI models train kiye. Jab AI ne kaha "97% sure", tab woh sirf **23–48%** baar sahi tha, yaani coin flip (50%) se bhi kharab. Isliye **"97% accuracy" ka claim jhootha hoga**, aur hum yeh claim nahi karte.
5. **Agla raasta:** order-book data (AI model v3) + limit orders (cost ~85% tak kam). Iske liye server par 2–4 hafte continuous data chahiye.

Short mein: **app aur system ban gaya hai, lekin profitable strategy abhi nahi mili.** Hum yeh client ko seedha bata rahe hain, chhupa nahi rahe.

> Side note: client jis platform ki baat kar raha tha (148k dikhata hai par withdraw nahi hota) aur uska "recovery" offer, dono **scam** lag rahe hain. Humne client ko paise bhejna band karne aur FBI (IC3), FTC aur CFTC ko report karne ki salah di thi.

---

## 3. Milestones ka status

| Milestone | Kya | Status |
|---|---|---|
| **M1** | Research + working prototype (paper trading) | ✅ Done, **payment mil gaya** |
| **M2** | Coinbase connect, BTC Perp, AI training, studies | 🔄 Chal raha hai (bahut kaam ho gaya, kuch cheezein client par atki hain) |
| **M3** | Real money live trading (safe tarike se) | ⏳ M2 ke "go" decision ke baad hi |

---

## 4. Client abhi kya check kar sakta hai

### A. Test website
**URL:** https://testcaresortwork.co.in/coinbase-aiboat/

**Login:** do logins hain, password `dist/cpanel/CREDENTIALS.txt` mein hain (yeh file GitHub par nahi jaati).
- **Owner login** (aapka email): sab kuch dekh aur badal sakta hai.
- **Client login** (`client@coinbase-aiboat.demo`): sirf dekh sakta hai (viewer).

⚠️ Har baar naya cPanel package banane par **passwords badal jaate hain**. Naya zip upload karein toh client ko naya password bhejein.
⚠️ Test server **"replay mode"** mein hai: woh 2 Nov ka recorded paper-trading session dikhata hai (shared hosting par Python bot nahi chal sakta). Isliye Start / Stop buttons wahan disabled hain, yeh bug nahi hai.

**Website ke pages, aur har page par client kya dekhe:**

Menu ab simple hai: upar main pages, aur studies / AI / calculator **"Research"** section mein. Phone par neeche ek bar hai, jisme baaki pages ek **More** button ke andar hain.

| Page | Client kya dekhe |
|---|---|
| **Trade** (naya, login ke baad pehla page) | Client ka jaana-pehchana tareeka: amount aur time (15 sec se 5 min) chuno, **CALL** (BTC upar) ya **PUT** (BTC neeche) dabao, countdown dekho, result pao. Prices **real Coinbase** ke hain: trade buy price par khulta hai, sell price par band hota hai, aur dono taraf fee lagti hai. Balance **practice money** hai ($10,000, reset ho sakta hai), aur Coinbase ko kuch nahi bheja jaata. Isse client khud dekh lega ki 15 second ke trades mein kya hota hai. |
| **Bot dashboard** | Balance, next trade size (10%), BTC price chart, AI confidence gauges (CALL / PUT), recent trades |
| **Bot controls** | Start / Stop / Emergency stop buttons (test server par disabled), aur **risk settings** |
| ↳ **Edit settings** (sirf owner) | Confidence %, per-trade capital %, stop loss, holding time (15 sec se 1 day), daily loss limit, options ya BTC Perp, market ya limit order. Save karne ke liye password lagta hai, aur har change audit log mein jaata hai. |
| **Active trade** | Ek recorded trade ka 15-second replay (entry → exit) |
| **Trade history** | Saare trades; click karo toh poori detail (price, fees, time, P&L) |
| **Performance** | Win rate, total P&L, charts |
| **Holding-time study** | Options study ka result: kisi bhi holding time par profit nahi |
| **BTC Perp (futures)** | **Live Coinbase data** (har 3 sec): price, spread, cost; options vs perp cost comparison; perp study |
| **AI model** | AI v1 / v2 ke results, "confidence vs reality" chart (AI 97% bola, par asal mein kitna sahi tha) |
| **Strategy calculator** (naya) | Balance aur settings daalo → cost per trade, kitne contracts, aur **break-even ke liye kitna % sahi hona zaroori hai**. Yeh client ko khud dikhata hai ki 15-sec trades kyun impossible hain. |
| **Assets** (sirf owner) | Client ka apna Coinbase balance aur deposit address (QR ke saath), **sirf read-only**. Key connect karne ke baad hi dikhta hai. App kabhi paise move ya withdraw nahi kar sakta. |

### B. Android app (APK)
- GitHub Actions par cloud mein build hota hai (repo **coinbase-aibot**, Actions tab → latest build → APK download).
- **Naya: app ab server se connected hai (v0.3, 13 Nov)**, kyunki client sirf app chahta hai, website nahi. File: `dist/BTC-Options-Bot-app-v0.3.apk`.
  - **Asli login** (website wala hi email / password). Login phone ke secure storage mein rehta hai.
  - **Trade** tab: CALL / PUT practice, website jaisa hi (same balance, real Coinbase prices, real 0.10% fee).
  - **Bot** tab: Overview, Controls, Active trade, History, Performance (abhi recorded 2 Nov session) + **Settings** (owner password se edit).
  - **Assets** tab (sirf owner): balance, real taker / maker fee, deposit address **QR** ke saath, recent activity, Connect / Disconnect Coinbase.
  - **Research** tab: BTC Perp, AI model, Options study, **Calculator**.
  - Coinbase key phone mein kabhi save nahi hoti, sirf server par encrypted.
- Abhi code alag branch (`mobile-app-server`) par hai; phone par test karke `main` mein merge karenge.
- **iPhone app** ke liye client ka Apple Developer account ($99 / saal) chahiye, abhi nahi hai.

### C. Documents / reports jo client ko diye
- Feasibility report + 13 technical documents (project folder mein `.md` files)
- Holding-time study ka **PDF**: `dist/client/BTC-Options-Holding-Time-Study.pdf`
- 3 milestones wala **proposal** (Claude Docs mein)

---

## 5. Date-wise kya bana (short)

| Date | Kaam |
|---|---|
| **2 Nov** | Feasibility research, saare documents, paper-trading bot (Python), backend (Laravel), website, Android app, cPanel test server |
| **3 Nov** | Holding-time study + PDF, Assets page (read-only wallet), proposal, scam guidance, APK update |
| **4 Nov** | Client ke Coinbase account ka check; **Connect Coinbase** (sirf View-only key accept hoti hai); BTC Perp live page + study |
| **5 Nov** | 2 saal ka BTC data download; **AI model v1 aur v2** trained + tested; order-book recorder start; AI model page (web + app) |
| **6 Nov** | **AI model v3** pipeline (order book); limit vs market order cost study; naya GitHub repo **coinbase-aibot**; **Edit settings** + **Strategy calculator** |
| **11 Nov** | Client ke "familiar process" ke liye: naya **Trade** page (CALL / PUT dabao, countdown, result; real Coinbase prices, practice money); menu simple kiya (Research alag, phone par More) |
| **13 Nov** | Client ne **View-only key connect** ki: real futures fee **0.10% taker** (humne 0.05% maana tha). Client sirf app chahta hai, isliye **mobile app ko server se joda**: asli login, Trade, Assets (QR + fees), Settings edit, Calculator |

---

## 6. Client se kya chahiye (inke bina M2 aage nahi badhega)

| # | Kya | Kyun |
|---|---|---|
| 1 | ✅ **Read-only Coinbase API key**: mil gayi aur connected (13 Nov). Fee 0.10% taker. Account mein abhi $0 dikh raha hai, client se confirm karna hai ki paisa kahan hai. | Real fee mil gayi; ab studies is fee par update karni hain |
| 2 | **Cloud server approval** (~$20–80 / mahina) | Bot aur recorder 24/7 chalne chahiye; abhi recorder sirf hamare PC par chalta hai |
| 3 | **Options historical data** (~$700+ / mahina), sirf agar options track continue karna hai | Options ka proper backtest |
| 4 | Likhit mein OK ki **BTC Perp** bhi test kar sakte hain | Proposal mein sirf options likha tha |
| 5 | Website aur app par **feedback** | Abhi changes sabse saste hain |
| 6 | **iPhone ya Android?** iPhone ho toh **Apple Developer account** ($99 / saal, client ke naam par) | Client sirf app chahta hai; iPhone par TestFlight se private install |

❌ Client se **kabhi** withdraw / transfer permission wali key mat lena. Live trading (M3) ke time bhi sirf View + Trade.

---

## 7. Aage kya baaki hai (hamari taraf se)

**Milestone 2 (abhi):**
- Server setup → recorder 2–4 hafte → **AI v3 training** on order-book data
- Paper bot mein **limit orders** add karna
- Lambe holding times aur "AI kab trade NA kare" wala test
- 2–4 hafte server par paper trading + weekly reports
- Mobile app: phone par test, `main` mein merge; iPhone build (client ke jawab ke baad)
- Studies / report ko real 0.10% fee par update karna
- Last mein **Go / No-go report**: options ya perp, aur kya strategy kaam karti hai

**Milestone 3 (sirf "go" ke baad):**
- Real Coinbase orders, safety limits, 2-factor login, monitoring
- Chhote paise ke saath 2 hafte ka pilot
- iPhone app, Android release, handover

---

## 8. Client ko kya bolna hai (agar woh pooche "kya check karun?")

> Please test website kholiye (link + login neeche). Yeh 5 cheezein dekhiye:
> 1. **Strategy calculator**: apna balance daaliye aur dekhiye ki har holding time par break-even ke liye kitna % sahi hona padega.
> 2. **Bot controls → Edit settings**: aap khud saare risk settings badal sakte hain (password se).
> 3. **BTC Perp page**: Coinbase ka live data aur cost comparison.
> 4. **AI model page**: AI ke results, honestly.
> 5. **Assets**: apni View-only Coinbase key connect kariye, taaki hum aapki real fee dekh sakein.

---

## 9. Technical cheezein (agar developer se baat karni pade)

- **Code:** GitHub private repo `caresortmanoj1022/coinbase-aibot`, branch `main`
- **Stack:** Python (bot + AI), Laravel 12 (backend + website), Flutter (Android app), SQLite (abhi; live ke liye PostgreSQL + Redis)
- **Tests:** backend 36 pass, engine 21 pass
- **Test server package:** `infra/build-cpanel.sh` chalao → `dist/cpanel/coinbase-aiboat-deploy.zip` banta hai → cPanel par upload
- **Safety rules jo hum follow karte hain:** mobile app mein koi secret nahi; withdrawal permission kabhi nahi; fake data ya fake accuracy kabhi nahi; live trading client ki permission ke bina band
