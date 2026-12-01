# production-rebels

Statische Webseite für **Production Rebels** – Neuaufbau als reine HTML-Seite (erster Versuch, „v2"-Concept).

## Inhalt

- `index.html` – kompletter One-Pager (inline CSS/JS, Hero-Stern als inline SVG; läuft auch lokal per `file://`)
- `assets/logo.png` – echtes Production-Rebels-Logo (Quelle: `production-rebels.com` → `wp-content/uploads/2024/04/Logo-1.png`)
- `assets/favicon.png` + `assets/icons/icon-01..06.png` – Favicon & Icons (Quelle: Uploads der Live-Seite, `ai-generator-*`)
- `robots.txt`, `sitemap.xml`, `llms.txt` – SEO/KI-Auffindbarkeit (Ziel-Domain: `production-rebels.com`)

## Lokal starten

`index.html` im Browser öffnen, oder im Ordner: `python3 -m http.server` → http://localhost:8000

## Design & Inhalt (Concept pr_2.pdf + Prot-Rebel 1/2)

Dunkles Neon-Design (Violett/Blau/Gold/Rot auf Near-Black), Arial. Der 8-Arm-Stern im Hero baut sich animiert auf (Idee → Prototyp → Vorserie → Serie). Sektionen: Hero mit Leistungs-Keywords, 6-Schritte-Prozess (Idee → Planen → Testen → Produzieren → Launchen → Vermarkten), Netzwerk + Stimmen, Vision/Was wir können (Förder-Check), Partner/Förderungen, News mit Schlagwörtern, FuckUps, Die Rebells, Kontakt, Impressum/Datenschutz.

Kontaktdaten (WOJcon): productionrebels@wojcon.de · 0228 – 92669692 · Wolbersacker 10, 53359 Rheinbach (lokales Büro: Bonn).


## Update (Design v3)

Design der Live-Seite (WordPress/Divi) übernommen: weißer Grund, Lila `#b94ce8` als Akzentfläche, Heebo (Überschriften) + Lato (Text), Karten mit Schatten, Pillen-Buttons, Original-Logo/Hero-Grafik/Icons in `assets/img/`. Inhalte und SEO-Dateien unverändert (WOJcon-Kontaktdaten). Schriften kommen per Google-Fonts-Link (Datenschutztext ergänzen oder lokal einbinden).

## Update (Dez 2026)

- Kunden: Coturn, The Oater, LymphDot, CUBE Systems; Partner: Digital Hub Bonn/LevelHub, WFEG Rheinbach
- Kontaktformular im Chat-Stil über Web3Forms: in `index.html` den Wert `WEB3FORMS-KEY-HIER-EINTRAGEN` durch den eigenen Access Key ersetzen (kostenlos auf web3forms.com, Ziel: productionrebels@wojcon.de). Bis dahin zeigt das Formular einen Hinweis auf die E-Mail-Adresse.
- Schriften lokal in `assets/fonts/` (Heebo 700, Lato 400/700/900, OFL-Lizenz), keine Google-Fonts-Verbindung mehr
- Vorschaubild für Shares: `assets/og-image.png` (1200×630)

## Update Runde 3 (Dez 2026) – Logo-Farben, Stufen, Fuckup-Wand

- Farben aus dem Logo: Gelb `#EBBB46`, Pink-Rot `#DA4A66`, Lila `#8656A3`, Indigo `#3D4A9A` (Neon-Lila `#b94ce8` ersetzt); PDF und `og-image.png` angepasst
- Neuer Bereich „Von eurem Prototyp zur Produktionsreife“ (`#stufen`) mit den Stern-Zeichen aus dem Moodboard (`assets/stufen/`); „Hier stehe ich“ füllt den Chat vor
- Netzwerk: Text und Chat nebeneinander, Antwort-Buttons Idee/Prototyp/Vorserie/Serie, Felder klappen beim Tippen auf
- Fuckup-Wand (Whiteboard mit Post-its) + Formular „Fuckup melden“
  - **Neue Fuckups nur nach Freigabe durch Jörg eintragen**: in `index.html` im Array `FUCKUPS` einen Eintrag ergänzen (`text`, `lehre`, `name`, `phase`)
- Ablauf Schritt 4: Bubble „Wiederholbare Qualität“
- Handschrift-Schrift Caveat lokal in `assets/fonts/` (OFL)
- Beide Formulare nutzen denselben Web3Forms Access Key (Ziel: productionrebels@wojcon.de), eingetragen in `index.html`
