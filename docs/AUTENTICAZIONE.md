# Autenticazione BudgetApp

## Perimetro e modello

- Un account locale personale, senza registrazione pubblica, reset via email o tabella utenti. Credenziali in `/etc/budgetapp/auth.json`, fuori dal repository e dalla document root; hash Argon2id se disponibile, bcrypt altrimenti.
- URL applicazione: `/BudgetApp/`. `index.php` indirizza alla pagina Login o alla dashboard; le cinque pagine applicative rimandano al login conservando una destinazione ammessa.
- Tutti i 63 file PHP preesistenti caricano `auth/guard.php` prima dell'output o delle query. Gli endpoint in `php/` (incluse sottocartelle count e json) restituiscono 401 JSON senza sessione. I due helper db/utility, i componenti, gvariable e gli script legacy query/queryalter/moddate non sono eseguibili direttamente via HTTP (404). I tre script legacy restano disponibili da CLI, da utilizzare solo consapevolmente.
- POST richiede token CSRF valido, anche per AJAX e import CSV multipart. Gli endpoint di scrittura ins*, upd*, update_*, dis*, upload* sono solo POST. Il client comune applica il token esclusivamente alle richieste XMLHttpRequest same-origin verso php/; non dipende dalle molteplici inclusioni di jQuery.
- Cookie host-only Secure, HttpOnly, SameSite=Lax, path /BudgetApp/. Sessione inattiva 30 minuti, durata massima 12 ore, rigenerazione ID dopo login, distruzione al logout. Cambio password invalida le sessioni già emesse.
- 5 tentativi falliti in 15 minuti per l'unico account, persistenti e condivisi tra processi (flock). Il limite globale evita bypass via cambio IP, ma un attaccante può causare un blocco temporaneo: affiancare rate limit WAF/Nginx. Non vengono utilizzati header IP inoltrati.
- Nessuna migrazione o modifica alle query di BudgetApp. I precedenti endpoint di scrittura restano compatibili per l'interfaccia web; eventuali client esterni (per esempio inserimento rapido, script o shortcut) senza sessione e CSRF ora sono rifiutati. Non creare eccezioni anonime: valutare un'autenticazione API separata se necessaria.
- Non è una revisione completa contro SQL injection/XSS: alcuni endpoint legacy usano query concatenate e il codice storico contiene credenziali DB di fallback. Pianificare rotazione delle credenziali e loro rimozione in una modifica separata; non pubblicare la directory .git.

## Configurazione (Debian, esempio utente PHP www-data)

Prima verificare quale utente/gruppo esegue PHP (Apache o PHP-FPM). Sostituire www-data con quello effettivo se differente. Eseguire sul server applicativo, dalla root della copia di collaudo:

```bash
sudo install -d -o root -g www-data -m 0750 /etc/budgetapp
sudo install -d -o www-data -g www-data -m 0700 /var/lib/budgetapp/auth
sudo install -d -o www-data -g www-data -m 0700 /var/lib/budgetapp/auth/sessions
sudo -v
read -r -p 'Nome utente BudgetApp: ' BA_USER
read -rs -p 'Password BudgetApp (almeno 14 caratteri): ' BA_PASSWORD; printf '\n'
read -rs -p 'Ripeti password: ' BA_CONFIRM; printf '\n'
if [ "$BA_PASSWORD" = "$BA_CONFIRM" ]; then
  printf '%s' "$BA_PASSWORD" | sudo php scripts/configure-auth.php "$BA_USER" www-data
else
  printf 'Le password non coincidono. Nessuna modifica.\n'
fi
unset BA_PASSWORD BA_CONFIRM BA_USER
sudo -u www-data test -r /etc/budgetapp/auth.json && sudo -u www-data test -w /var/lib/budgetapp/auth/sessions
```

Per sostituire le credenziali ripetere il comando di configurazione con `--rotate` dopo il gruppo; non è necessario modificare Git o il DB. La password non compare negli argomenti del processo o nella cronologia shell. Il programma non sovrascrive una configurazione esistente senza --rotate. Se la configurazione o la directory sessioni non sono disponibili, l'applicazione rifiuta l'accesso (503): non esiste una password predefinita. Il nome utente è configurabile. Le variabili BUDGET_AUTH_CONFIG e BUDGET_AUTH_STATE_DIR consentono percorsi alternativi amministrativi, ad esempio in test; devono essere esterni alla directory dell'applicazione.

## Reverse proxy e protezione statici

Verificare HTTPS pubblico, nessuna esposizione HTTP diretta del backend, no cache proxy per le risposte private. Il cookie è sempre Secure anche dietro TLS termination; non fidarsi di header X-Forwarded-Proto provenienti dal client. Non cambiare l'architettura Nginx esistente.

Per il virtual host che espone BudgetApp, impedire accesso via HTTP a .git, file nascosti, docs, scripts, tests e auth, oltre a qualsiasi dump/backup/config non PHP. Esempio regole da integrare nel server block esistente (verificare la precedenza delle location, eventuali ^~ e i rewrite prima del reload):

```nginx
location ~* ^/BudgetApp/(?:[^/]+/)*\. { return 404; }
location ~* ^/BudgetApp/(?:auth|docs|scripts|tests)/ { return 404; }
location = /BudgetApp/oldutilis { return 404; }
```

Le regole non sostituiscono il controllo PHP. Anche sul backend impedire l'accesso ai file statici riservati. Se il backend usa una location ^~ o un alias diverso, adattare le regole effettive. Non applicarle a cieco. `nginx -t` prima di qualsiasi reload. Il path pubblico /BudgetApp/ deve essere inoltrato al backend e risolvere index.php; se l'indice PHP non è configurato, usare direttamente /BudgetApp/Login.php. Il root / del dominio rimane indipendente e può continuare a restituire 403. Per l'healthcheck scegliere GET /BudgetApp/Login.php (200 se non autenticato e configurato) anziché /; le pagine riservate senza sessione devono dare 303 e gli endpoint 401.

## Collaudo

`python3 tests/test_auth.py` esegue lint PHP e test di integrazione HTTP su una copia temporanea, con credenziali e sessioni fittizie, senza accedere a MariaDB. Verificare anche sul server di test in HTTPS: login, password errata, URL diretti, scadenza, logout, import CSV, inserimento/modifica, rate, associazioni, report e AJAX. Verificare tutti gli eventuali client esterni. Mai usare il database reale per le prove di scrittura automatiche.

Per rollback: tornare al branch/commit precedente soltanto nell'ambiente di collaudo; la configurazione e lo stato esterni al repository non alterano il database. Non tornare a un codice senza autenticazione su un sito esposto a Internet senza una protezione equivalente.
