# GameBacklog

Veb aplikacija za vođenje lične biblioteke video igara. Korisnici pretražuju katalog, dodaju igre u svoju
biblioteku i za svaku beleže status (na listi, igram, završeno, odustao), ocenu, javnu recenziju, privatne
beleške, datume i broj odigranih sati. Moderatori održavaju katalog i recenzije, a administrator upravlja ulogama.

Studentski projekat – čist PHP bez framework-a, MariaDB, HTML/CSS i malo JavaScript-a.

## Mogućnosti po ulogama

**Gost**
- početna strana: najbolje ocenjene igre, nedavno dodate igre, najnovije recenzije
- katalog sa pretragom, filterima (žanr, platforma, godina), sortiranjem i paginacijom
- stranica igre sa prosečnom ocenom, žanrovima, platformama i recenzijama
- javni profili korisnika
- registracija i prijava

**Korisnik** – sve kao gost, plus:
- „Moja biblioteka“: dodavanje, izmena i brisanje igara, tabovi po statusu
- ocene 1–10, javne recenzije i privatne beleške
- „Moja statistika“: brojevi, sati po žanru i grafikon završenih igara po mesecima
- izvoz biblioteke u CSV (za Excel) i JSON
- podešavanja: korisničko ime, e-mail, javni ili privatni profil, promena lozinke

**Moderator** – sve kao korisnik, plus:
- dodavanje, izmena i brisanje igara, sa otpremanjem omota (JPG, PNG, WEBP)
- upravljanje žanrovima i platformama
- sakrivanje i vraćanje recenzija (meko brisanje – tekst se ne briše)
- reset neprimerenog korisničkog imena
- „Statistika sistema“: korisnici po ulogama, registracije po mesecima, najpopularnije i najbolje ocenjene igre

**Administrator** – sve kao moderator, plus:
- pregled korisnika sa pretragom i promena uloga (bez menjanja sopstvene uloge; poslednji administrator ne može biti uklonjen)

## Tehnologije

- PHP 8.2 (bez framework-a i bez Composer-a), PDO
- MariaDB (XAMPP)
- HTML, CSS (jedan fajl), vanilla JavaScript
- Chart.js 4.4.1 sa CDN-a – samo na stranicama sa statistikom
- RAWG API – jednokratno preuzimanje omota za test igre (alat iz komandne linije, nije deo aplikacije)

## Pokretanje (XAMPP)

1. Kopirati projekat u `C:\xampp\htdocs\gameBacklog` i pokrenuti Apache i MySQL u XAMPP-u.
2. U phpMyAdmin-u napraviti bazu `gamelog` (kolacija `utf8mb4_unicode_ci`) i uvesti redom `sql/schema.sql` i `sql/seed.sql`.
3. Kopirati `config/config.example.php` u `config/config.local.php` i upisati podatke za bazu
   (`base_url` mora odgovarati imenu foldera, npr. `/gameBacklog`).
4. Otvoriti `http://localhost/gameBacklog/`.

Ponovno uvoženje `sql/seed.sql` vraća test podatke u početno stanje.

## Test nalozi

Lozinka za sve naloge: **`password123`**. Prijava radi i sa korisničkim imenom i sa e-mailom.

| Korisničko ime | E-mail | Uloga | Napomena |
|---|---|---|---|
| `admin` | admin@gamebacklog.test | administrator | |
| `moderator` | moderator@gamebacklog.test | moderator | |
| `marko` | marko@gamebacklog.test | korisnik | najviše igara u biblioteci |
| `ana` | ana@gamebacklog.test | korisnik | privatan profil |
| `jovan` | jovan@gamebacklog.test | korisnik | |

## Struktura projekta

```
gameBacklog/
├── admin/            moderacija i administracija (igre, žanrovi/platforme, recenzije, korisnici, statistika)
├── api/export.php    izvoz biblioteke (CSV / JSON)
├── config/           konekcija sa bazom; config.local.php nije u git-u
├── docs/             ER dijagram, snimci ekrana
├── includes/         init, pomoćne funkcije, prijava/uloge, header/footer, delovi šablona
├── public/           CSS, JavaScript, slike, omoti (uploads/covers)
├── sql/              schema.sql i seed.sql
├── tools/            fetch_seed_covers.php – alat za omote (samo komandna linija)
└── *.php             stranice: početna, katalog, igra, biblioteka, unos, profil, statistika, prijava...
```

## Bezbednost

- **SQL injection** – svi upiti sa korisničkim podacima su prepared statements (PDO); sortiranje i imena tabela samo iz belih lista
- **XSS** – svaki ispis podataka ide kroz `htmlspecialchars` (funkcija `e()`)
- **CSRF** – token u svakoj POST formi, provera pre obrade; brisanje i ostale izmene rade samo preko POST-a
- **Lozinke** – `password_hash` / `password_verify` (bcrypt); nov ID sesije pri prijavi i promeni lozinke
- **Kontrola pristupa** – `require_login()` / `require_role()` na vrhu svake zaštićene stranice; uloga se čita iz baze pri svakom zahtevu
- **Vlasništvo** – korisnik menja samo svoje unose (`AND user_id = ?`, ID iz sesije); tuđi unos daje 404
- **Privatnost** – privatan profil vide samo vlasnik i administrator; privatne beleške se ne prikazuju drugima
- **Otpremanje omota** – provera stvarnog tipa fajla (`finfo`), nasumično ime fajla, najviše 2 MB
- **Neočekivan ulaz** – bezbedno čitanje `$_GET`/`$_POST` (nizovi umesto teksta ne ruše stranicu), validacija svih polja
- **Open redirect** – adresa za povratak se pravi na serveru od dozvoljenih vrednosti, nikad iz zahteva
- **Tajni podaci** – lozinka baze i API ključ su u `config.local.php`, van git-a

## Snimci ekrana

### Početna strana
![Početna strana](docs/screenshots/pocetna.png)

### Katalog
![Katalog](docs/screenshots/katalog.png)

### Stranica igre
![Stranica igre](docs/screenshots/igra.png)

### Moja biblioteka
![Moja biblioteka](docs/screenshots/biblioteka.png)

### Moja statistika
![Moja statistika](docs/screenshots/statistika.png)

### Moderacija
![Moderacija](docs/screenshots/moderacija.png)

### Administracija korisnika
![Administracija korisnika](docs/screenshots/administracija.png)

## Izvori

Podaci i slike omota test igara: [RAWG](https://rawg.io).

## Licenca

MIT – vidi [LICENSE](LICENSE).
