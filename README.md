# Contao Besslichschmuck KI

Eigenständiges Contao-Zusatzbundle für die KI-gestützte Schmuckartikelsuche.
Es baut auf dem Paket `pbd-kn/contao-besslichschmuck` auf.

- Backend-Modul zur Einzel- und Blockanalyse veröffentlichter Schmuckartikel.
- Lokaler KI-Index mit Änderungserkennung für Beschreibung und Originalbild.
- Freitextsuche im Backend und als Inhaltselement `schmucksuche_ki` im Frontend.
- Ergebnisdarstellung mit Originalbildern, aktuellen Preisen aus der Tabellenverwaltung und Detailseiten-Links.

## Voraussetzungen

- PHP 8.3 oder neuer innerhalb der Composer-Anforderung
- Contao 5.7
- Installiertes Schmuck-Bundle und konfigurierte aktive Preisliste
- OpenAI-API-Zugang

Den API-Schlüssel serverseitig als `OPENAI_API_KEY` in der lokalen Contao-Umgebung
konfigurieren. Das Modell lässt sich über `BESSLICH_KI_MODEL` einstellen
(Standard: `gpt-4.1-mini`).

Im Contao-Backend unter **Tabellenverwaltung → KI-Schmuckanalyse** den Index
aufbauen und aktualisieren. Die **KI-Schmuckartikelsuche** dient zum Testen
des Indexes. Für die Website steht das gleichnamige Inhaltselement bereit.

## KI-Index auf eine andere Installation übertragen

Im Backend unter **KI-Schmuckanalyse** den aktuellen KI-Index als JSON-Datei
exportieren. Auf der Zielinstallation dieselbe Datei importieren. Die Zuordnung
erfolgt über den Schmuckartikelnamen, unabhängig von der lokalen Inhaltselement-ID.
Nur Artikel mit übereinstimmenden Beschreibungs- und Bildprüfsummen werden übernommen.
Bereits aktuelle Ergebnisse bleiben erhalten. Abweichungen werden im Importbericht
angezeigt. Der Transfer benötigt keine KI-API-Aufrufe.
