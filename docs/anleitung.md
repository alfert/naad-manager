# Anleitung

So benutzt du NAAD Manager auf der Website. Alles hier geht in WordPress selbst.
Du brauchst dafür ein Konto als Administrator.

- [Einmal einrichten](#einmal-einrichten)
- [Konzerte anlegen](#konzerte-anlegen)
- [Anmeldungen verwalten](#anmeldungen-verwalten)
- [Besuchern schreiben](#besuchern-schreiben)
- [Liste für den Einlass drucken](#liste-für-den-einlass-drucken)
- [Gästeliste für den Veranstalter](#gästeliste-für-den-veranstalter)
- [Was Besucher erleben](#was-besucher-erleben)
- [Alle Shortcodes](#alle-shortcodes)

## Einmal einrichten

Ein *Shortcode* ist ein kurzer Text in eckigen Klammern. Auf der Website
erscheint an seiner Stelle zum Beispiel die Konzertliste.

1. Lege drei Seiten an und füge jeweils den Shortcode ein:

   | Seite | Shortcode |
   |---|---|
   | Konzerte | `[naad_concerts]` |
   | Anmeldung | `[naad_registration]` |
   | Abmeldung | `[naad_cancellation]` |

   In Elementor nimmst du dafür das Widget *Shortcode*, im normalen
   WordPress-Editor den Block *Shortcode*.
2. Öffne *Einstellungen → Lesen* und wähle unter *NAAD Manager* die Seite für die
   Konzertanmeldung und die Seite für die Konzertabmeldung aus.
3. Ins Menü der Website gehört nur die Seite *Konzerte*. Zur Anmeldung kommen
   Besucher über die Konzertliste, zur Abmeldung über den Link in ihrer E-Mail.

Solange Schritt 2 fehlt, zeigt die Konzertliste keine Links zur Anmeldung, und
die E-Mails enthalten keinen Abmeldelink.

## Konzerte anlegen

1. Lege unter *Konzerte → Veranstaltungsorte* zuerst den Ort mit Adresse und
   Anzahl der Plätze an. Das ist nur einmal pro Ort nötig.
2. Klicke unter *Konzerte* auf *Konzert hinzufügen* und gib Name, Datum und Ort
   ein.
3. Mit *Besucher können sich online anmelden* öffnest oder schließt du die
   Anmeldung. Das kannst du jederzeit ändern.

Das Konzert erscheint sofort in der Liste auf der Website. Nach dem Termin wandert
es von selbst zu den vergangenen Konzerten.

### Wenn sich etwas ändert

- **Neuer Termin oder Ort:** Die Besucher erfahren davon **nicht** automatisch.
  Schreib ihnen eine E-Mail.
- **Mehr Plätze:** Besucher auf der Warteliste rücken nach und bekommen Bescheid.
- **Weniger Plätze:** Wer schon bestätigt ist, bleibt bestätigt. Ist das Konzert
  dadurch überbucht, siehst du eine Warnung.
- **Konzert fällt aus:** Schließe zuerst die Anmeldung, schreib dann allen
  Besuchern und lösche danach das Konzert.
- **Löschen:** Mit dem Konzert werden auch alle Anmeldungen gelöscht. Das lässt
  sich nicht rückgängig machen, und niemand wird benachrichtigt.

## Anmeldungen verwalten

Unter *Konzerte* führt der Link *Anmeldungen* zur Liste eines Konzerts. Sie zeigt
bestätigte Besucher nach Namen sortiert, dann die Warteliste in ihrer Reihenfolge
und zuletzt die Stornierungen.

**Jemanden anmelden:** Fülle unten auf der Seite *Anmeldung hinzufügen* aus. Das
geht auch, wenn die Anmeldung geschlossen ist, und mit mehr als 5 Plätzen.

**Besucher ohne E-Mail-Adresse:** Trage unter *Anderer Kontakt* zum Beispiel den
Instagram-Namen ein. Die Nachrichten für diese Besucher gehen an die
Administrator-E-Mail-Adresse der Website, und du gibst sie weiter.

**Jemanden abmelden:** Klicke auf *Anmeldung stornieren* und bestätige. Der
Besucher bekommt eine E-Mail.

### So funktioniert die Warteliste

- Reichen die freien Plätze nicht, kommt die Anmeldung auf die Warteliste.
- Wird etwas frei, rücken Besucher der Reihe nach nach.
- Niemand wird übersprungen. Braucht der Erste 4 Plätze und nur 2 sind frei,
  warten auch alle hinter ihm. Deshalb können Plätze frei sein, obwohl Leute
  warten.
- Braucht jemand mehr Plätze, als der Ort überhaupt hat, blockiert er die
  Warteliste. Dann siehst du eine Warnung und solltest dich mit ihm abstimmen.

## Besuchern schreiben

1. Klicke in der Liste der Anmeldungen auf *E-Mail an Besucher*.
2. Schreib Betreff und Nachricht. Anrede, Konzertdaten und Abmeldelink kommen
   automatisch dazu.
3. Schick die E-Mail zuerst mit *Nur ich, als Test* an dich selbst.
4. Wähle dann, wer sie bekommt: bestätigte Besucher, die Warteliste oder alle.

Jeder bekommt eine eigene E-Mail und sieht die anderen Adressen nicht. Konnte sie
einigen nicht geschickt werden, siehst du deren Namen. Sende sie dann einfach noch
einmal: Sie geht nur an die, die noch fehlen.

Besucher ohne E-Mail-Adresse stehen unter dem Formular. Ihnen gibst du selbst
Bescheid.

## Liste für den Einlass drucken

Klicke in der Liste der Anmeldungen auf *Liste drucken*. Im Druckfenster kannst du
sie auch als PDF speichern.

Gedruckt werden die bestätigten Besucher und die Warteliste, jeweils mit einem
Kästchen zum Abhaken. Unter *Stand* siehst du, wie aktuell der Ausdruck ist.

Die Liste enthält Namen und Kontaktdaten. Lass sie nicht offen liegen, und
vernichte sie nach dem Konzert.

## Gästeliste für den Veranstalter

Der Veranstalter kann die Besucher und die Warteliste selbst ansehen und
ausdrucken, ohne Konto in WordPress. Er sieht nur Namen und Plätze, keine
Kontaktdaten, und kann nichts ändern.

1. Öffne die *Anmeldungen* des Konzerts und klicke unter *Gästeliste für den
   Veranstalter* auf *Link erstellen*.
2. Kopiere den Link und schick ihn dem Veranstalter.

- **Der Link ist geheim:** Wer ihn hat, sieht die Namen. Schick ihn nur an den
  Veranstalter.
- **In falsche Hände geraten?** Mit *Link ersetzen* gibt es einen neuen, und der
  alte funktioniert sofort nicht mehr. Mit *Link abschalten* gibt es keinen mehr.
- **Ablauf:** 7 Tage nach dem Konzert funktioniert der Link nicht mehr. Bekommt
  das Konzert danach ein neues Datum, erstelle einen neuen Link. Verschiebst du
  es vorher, gilt der alte Link weiter.
- **Hinweis für Besucher:** Solange es den Link gibt, steht im Anmeldeformular,
  dass der Veranstalter Namen und Plätze sieht. Erstelle ihn deshalb am besten,
  bevor du die Anmeldung öffnest.

## Was Besucher erleben

1. In der Konzertliste klicken sie auf *Anmelden* oder, wenn das Konzert voll ist,
   auf *Auf die Warteliste*.
2. Sie geben Name, E-Mail-Adresse und bis zu 5 Plätze an.
3. Sie sehen sofort, ob ihre Plätze reserviert sind, und bekommen eine E-Mail.
4. Zum Abmelden öffnen sie den Link in der E-Mail und klicken auf *Anmeldung
   stornieren*.

Mit derselben E-Mail-Adresse kann man sich pro Konzert nur einmal anmelden. Wer
mehr oder weniger Plätze braucht, meldet sich ab und neu an. Bei einem vollen
Konzert landet man dann am Ende der Warteliste; hilf in dem Fall lieber selbst.

**Diese E-Mails gehen automatisch raus:**

| Anlass | Inhalt |
|---|---|
| Anmeldung mit freien Plätzen | Plätze sind reserviert, mit Abmeldelink |
| Anmeldung ohne genug freie Plätze | Platz auf der Warteliste, mit Abmeldelink |
| Nachrücken von der Warteliste | Plätze sind jetzt reserviert, mit Abmeldelink |
| Abmeldung | Bestätigung der Stornierung |
| Zweite Anmeldung mit derselben Adresse | Hinweis und noch einmal der Abmeldelink |

**Wenn jemand keine E-Mail bekommt:** Bitte ihn, im Spam-Ordner nachzusehen.
Meldet er sich mit derselben Adresse noch einmal an, geht der Abmeldelink erneut
raus, höchstens alle 10 Minuten.

**„Zu viele Anmeldungen in kurzer Zeit“:** Von einem Internetanschluss sind 5
Anmeldungen in 10 Minuten möglich. Das schützt vor Missbrauch. Melden sich viele
Leute im selben WLAN an, trag sie besser selbst ein.

## Alle Shortcodes

Diese Übersicht findest du auch in WordPress: unter *Konzerte* oben rechts auf
*Hilfe* klicken.

| Shortcode | Zeigt |
|---|---|
| `[naad_concerts]` | Kommende Konzerte |
| `[naad_concerts limit="3"]` | Nur die nächsten drei, gut für die Startseite |
| `[naad_concerts show="past"]` | Vergangene Konzerte, das neueste zuerst |
| `[naad_concerts show="all"]` | Vergangene und kommende Konzerte |
| `[naad_concerts show="all" from="2027-01-01" to="2027-12-31"]` | Alle Konzerte in einem Zeitraum, der letzte Tag zählt mit |
| `[naad_registration]` | Anmeldung für das Konzert, das in der Liste angeklickt wurde |
| `[naad_registration concert="3"]` | Anmeldung für ein bestimmtes Konzert |
| `[naad_cancellation]` | Abmeldung über den Link in der E-Mail |

Die Zahl bei `concert` ist die Nummer des Konzerts. Sie steht unter *Konzerte* in
der Spalte *Nr.*
