# Contao Besslichschmuck KI

Eigenständiges Contao-Zusatzbundle für die KI-gestützte Schmuckartikelsuche.
Es baut auf dem Paket `pbd-kn/contao-besslichschmuck` auf.

- Backend-Modul zur Einzel- und Blockanalyse veröffentlichter Schmuckartikel.
- Lokaler KI-Index mit Änderungserkennung für Artikeltexte, Preislistenbeschreibung, Hauptbild und Detailfotos.
- Freitextsuche im Backend und als Inhaltselement `schmucksuche_ki` im Frontend.
- Ergebnisdarstellung mit Originalbildern, aktuellen Preisen aus der Tabellenverwaltung und Detailseiten-Links.

## Voraussetzungen

- PHP 8.3 oder neuer innerhalb der Composer-Anforderung
- Contao 5.7
- Installiertes Schmuck-Bundle und konfigurierte aktive Preisliste
- OpenAI-API-Zugang

Den API-Schlüssel serverseitig als `OPENAI_API_KEY` in der lokalen Contao-Umgebung
konfigurieren. Das Standardmodell für die Analyse und Suche lässt sich über
`OPENAI_MODEL` einstellen.

Im Inhaltselement `schmucksuche_ki` kann unter **KI-Einstellungen → OpenAI-Modell**
ein eigenes Modell für die Frontend-Suche eingetragen werden. Bei leerem Feld
wird das Standardmodell verwendet. Für die KI-Analyse und KI-Suche im Backend
muss OPENAI_MODEL konfiguriert sein, sobald die OpenAI-API benötigt wird.

Im Contao-Backend unter **Tabellenverwaltung → KI-Schmuckanalyse** den Index
aufbauen und aktualisieren. Die **KI-Schmuckartikelsuche** dient zum Testen
des Indexes. Für die Website steht das gleichnamige Inhaltselement bereit.

Die Analyse erfasst Hauptmetall, weitere Metalle und Besatz einschließlich
Stein- und Perlenfarben. Alle veröffentlichten Artikel sind anhand der Texte
und der aktiven Preisliste durchsuchbar. Die aktuelle Fotoanalyse ergänzt diese
Daten. Nach einer Änderung des Analyseverfahrens werden ältere Einträge in der
KI-Schmuckanalyse als zu aktualisieren angezeigt. Die Blockanalyse kann alle
ausstehenden, veralteten und fehlgeschlagenen Einträge automatisch bearbeiten.

Eindeutige Suchanfragen nach Schmuckart, Hauptmetall, Stein oder Perle,
Besatzfarbe und Preisgrenze werden direkt anhand des aktuellen Indexes geprüft.
Nur unklare Artikelmerkmale und komplexere Suchbedingungen benötigen die KI-API.
Folgefragen verwenden die aufgelöste Suchanfrage und können ebenfalls direkt
im Index ausgewertet werden.

## KI-Index auf eine andere Installation übertragen

Im Backend unter **KI-Schmuckanalyse** den aktuellen KI-Index als JSON-Datei
exportieren. Auf der Zielinstallation dieselbe Datei importieren. Die Zuordnung
erfolgt über den Schmuckartikelnamen, unabhängig von der lokalen Inhaltselement-ID.
Nur Artikel mit übereinstimmenden Beschreibungs- und Bildprüfsummen werden übernommen.
Indexdateien der Version 2 enthalten die erweiterten Schmuckeigenschaften.
Ältere Indexdateien müssen nach der Neuanalyse erneut exportiert werden.
Bereits aktuelle Ergebnisse bleiben erhalten. Abweichungen werden im Importbericht
angezeigt. Der Transfer benötigt keine KI-API-Aufrufe.
