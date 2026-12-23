# German texts of the fork's own strings, merged into l10n/de*.json and
# l10n/de*.js by l10n/.fork-merge.py. de says "du", de_DE says "Sie".
# A plural is a pair of strings for each language.

STRINGS = {
    # Settings: grouping again and deleting
    'The new setting groups the faces of every account again. Choose what happens in your own account.': (
        'Die neue Einstellung gruppiert die Gesichter aller Konten neu. Wähle, was in deinem eigenen Konto passiert.',
        'Die neue Einstellung gruppiert die Gesichter aller Konten neu. Wählen Sie, was in Ihrem eigenen Konto passiert.'),
    'Choose what stays when the faces are grouped again.': (
        'Wähle, was beim Neugruppieren erhalten bleibt.',
        'Wählen Sie, was beim Neugruppieren erhalten bleibt.'),
    'Group only the unnamed faces again (recommended)': (
        'Nur unbenannte Gesichter neu gruppieren (empfohlen)',
        'Nur unbenannte Gesichter neu gruppieren (empfohlen)'),
    ('Your person keeps its name, hidden ones included. Faces you assigned by hand stay where they are.',
     'All your %n persons keep their names, hidden ones included. Faces you assigned by hand stay where they are.'): (
        ('Deine Person behält ihren Namen, auch wenn sie ausgeblendet ist. Von Hand zugeordnete Gesichter bleiben, wo sie sind.',
         'Alle deine %n Personen behalten ihren Namen, auch ausgeblendete. Von Hand zugeordnete Gesichter bleiben, wo sie sind.'),
        ('Ihre Person behält ihren Namen, auch wenn sie ausgeblendet ist. Von Hand zugeordnete Gesichter bleiben, wo sie sind.',
         'Alle Ihre %n Personen behalten ihren Namen, auch ausgeblendete. Von Hand zugeordnete Gesichter bleiben, wo sie sind.')),
    'Group everything again, keep what was set by hand': (
        'Alles neu gruppieren, von Hand gesetzte Zuordnungen bleiben',
        'Alles neu gruppieren, von Hand gesetzte Zuordnungen bleiben'),
    ('{lost} of %n person loses the name.', '{lost} of %n persons lose their names.'): (
        ('{lost} von %n Person verliert den Namen.', '{lost} von %n Personen verlieren den Namen.'),
        ('{lost} von %n Person verliert den Namen.', '{lost} von %n Personen verlieren den Namen.')),
    ('%n face you assigned by hand keeps its person.', '%n faces you assigned by hand keep their persons.'): (
        ('%n von Hand zugeordnetes Gesicht behält seine Person.', '%n von Hand zugeordnete Gesichter behalten ihre Person.'),
        ('%n von Hand zugeordnetes Gesicht behält seine Person.', '%n von Hand zugeordnete Gesichter behalten ihre Person.')),
    'Group everything again, delete what was set by hand too': (
        'Alles neu gruppieren, auch von Hand gesetzte löschen',
        'Alles neu gruppieren, auch von Hand gesetzte löschen'),
    ('Your person loses the name.', 'All %n persons lose their names.'): (
        ('Deine Person verliert ihren Namen.', 'Alle %n Personen verlieren ihren Namen.'),
        ('Ihre Person verliert ihren Namen.', 'Alle %n Personen verlieren ihren Namen.')),
    ('The %n face set by hand is deleted too, with every marking.', 'The %n faces set by hand are deleted too, with every marking.'): (
        ('Auch das %n von Hand gesetzte Gesicht wird gelöscht, mit allen Markierungen.', 'Auch die %n von Hand gesetzten Gesichter werden gelöscht, mit allen Markierungen.'),
        ('Auch das %n von Hand gesetzte Gesicht wird gelöscht, mit allen Markierungen.', 'Auch die %n von Hand gesetzten Gesichter werden gelöscht, mit allen Markierungen.')),
    'The other options only change your own account. In every other account all the names stay.': (
        'Die anderen Optionen ändern nur dein eigenes Konto. In allen anderen Konten bleiben alle Namen erhalten.',
        'Die anderen Optionen ändern nur Ihr eigenes Konto. In allen anderen Konten bleiben alle Namen erhalten.'),
    'Before an option that deletes names, Nextcloud asks for your password.': (
        'Vor einer Option, die Namen löscht, fragt Nextcloud nach deinem Passwort.',
        'Vor einer Option, die Namen löscht, fragt Nextcloud nach Ihrem Passwort.'),
    'Group the faces again': ('Gesichter neu gruppieren', 'Gesichter neu gruppieren'),
    'Group the persons again': ('Personen neu gruppieren', 'Personen neu gruppieren'),
    'Apply': ('Anwenden', 'Anwenden'),
    'Group again': ('Neu gruppieren', 'Neu gruppieren'),
    'Really delete all persons?': ('Wirklich alle Personen löschen?', 'Wirklich alle Personen löschen?'),
    ('All the names and assignments of %n person are deleted, {manual} of them set by hand.',
     'All the names and assignments of %n persons are deleted, {manual} of them set by hand.'): (
        ('Alle Namen und Zuordnungen von %n Person werden gelöscht, darunter {manual} von Hand gesetzte.',
         'Alle Namen und Zuordnungen von %n Personen werden gelöscht, darunter {manual} von Hand gesetzte.'),
        ('Alle Namen und Zuordnungen von %n Person werden gelöscht, darunter {manual} von Hand gesetzte.',
         'Alle Namen und Zuordnungen von %n Personen werden gelöscht, darunter {manual} von Hand gesetzte.')),
    'Without a backup this cannot be undone. Afterwards all faces are grouped again, and you have to name every person again.': (
        'Ohne Sicherung kann das nicht rückgängig gemacht werden. Danach werden alle Gesichter neu gruppiert, und du musst alle Personen neu benennen.',
        'Ohne Sicherung kann das nicht rückgängig gemacht werden. Danach werden alle Gesichter neu gruppiert, und Sie müssen alle Personen neu benennen.'),
    'Delete for good': ('Endgültig löschen', 'Endgültig löschen'),
    'Switch the analysis off?': ('Analyse abschalten?', 'Analyse abschalten?'),
    'All the analysis data is deleted, names and faces marked by hand included. When you switch it on again, all your photos are analyzed again.': (
        'Alle Analysedaten werden gelöscht, auch Namen und eingezeichnete Gesichter. Beim Wiedereinschalten werden alle deine Fotos neu analysiert.',
        'Alle Analysedaten werden gelöscht, auch Namen und eingezeichnete Gesichter. Beim Wiedereinschalten werden alle Ihre Fotos neu analysiert.'),
    'Switch the analysis off': ('Analyse abschalten', 'Analyse abschalten'),
    'Analyze the photos again?': ('Fotos neu analysieren?', 'Fotos neu analysieren?'),
    'The new size of the images is used for the photos analyzed from now on. The photos already analyzed, in every account, can be analyzed again with it. That can take a long time.': (
        'Die neue Bildgröße gilt für alle Fotos, die ab jetzt analysiert werden. Die schon analysierten Fotos aller Konten können damit neu analysiert werden. Das kann lange dauern.',
        'Die neue Bildgröße gilt für alle Fotos, die ab jetzt analysiert werden. Die schon analysierten Fotos aller Konten können damit neu analysiert werden. Das kann lange dauern.'),
    'The names stay either way.': ('Die Namen bleiben in beiden Fällen erhalten.', 'Die Namen bleiben in beiden Fällen erhalten.'),
    'Analyze all again': ('Alle neu analysieren', 'Alle neu analysieren'),
    'Only new photos': ('Nur neue Fotos', 'Nur neue Fotos'),

    # Admin settings: the bar
    ('%n unsaved change', '%n unsaved changes'): (
        ('%n ungespeicherte Änderung', '%n ungespeicherte Änderungen'),
        ('%n ungespeicherte Änderung', '%n ungespeicherte Änderungen')),
    'Unsaved changes': ('Ungespeicherte Änderungen', 'Ungespeicherte Änderungen'),
    'Discard': ('Verwerfen', 'Verwerfen'),
    'Nothing was changed.': ('Es wurde nichts geändert.', 'Es wurde nichts geändert.'),
    'The settings were saved, but your account could not be grouped again. Nothing was deleted.': (
        'Die Einstellungen sind gespeichert, aber dein Konto konnte nicht neu gruppiert werden. Es wurde nichts gelöscht.',
        'Die Einstellungen sind gespeichert, aber Ihr Konto konnte nicht neu gruppiert werden. Es wurde nichts gelöscht.'),
    'The settings were saved, but the photos could not be marked to be analyzed again.': (
        'Die Einstellungen sind gespeichert, aber die Fotos konnten nicht zur neuen Analyse vorgemerkt werden.',
        'Die Einstellungen sind gespeichert, aber die Fotos konnten nicht zur neuen Analyse vorgemerkt werden.'),
    'The changes were saved. They are used from the next run of the background job on, and all the names stay.': (
        'Die Änderungen sind gespeichert. Sie gelten ab dem nächsten Lauf der Hintergrundaufgabe, und alle Namen bleiben erhalten.',
        'Die Änderungen sind gespeichert. Sie gelten ab dem nächsten Lauf der Hintergrundaufgabe, und alle Namen bleiben erhalten.'),
    'The changes were saved. The faces of your account are grouped again on the next run of the background job.': (
        'Die Änderungen sind gespeichert. Die Gesichter deines Kontos werden beim nächsten Lauf der Hintergrundaufgabe neu gruppiert.',
        'Die Änderungen sind gespeichert. Die Gesichter Ihres Kontos werden beim nächsten Lauf der Hintergrundaufgabe neu gruppiert.'),
    'Named persons stay, unless you choose otherwise when applying.': (
        'Benannte Personen bleiben erhalten, außer du wählst beim Anwenden etwas anderes.',
        'Benannte Personen bleiben erhalten, außer Sie wählen beim Anwenden etwas anderes.'),
    'Applies to the photos analyzed from now on. When applying, you can choose to analyze the photos already analyzed again; the names stay.': (
        'Gilt für die Fotos, die ab jetzt analysiert werden. Beim Anwenden kannst du die schon analysierten Fotos neu analysieren lassen, die Namen bleiben dabei erhalten.',
        'Gilt für die Fotos, die ab jetzt analysiert werden. Beim Anwenden können Sie die schon analysierten Fotos neu analysieren lassen, die Namen bleiben dabei erhalten.'),

    # Personal settings
    'There was an error trying to group your persons again': (
        'Beim Neugruppieren deiner Personen ist ein Fehler aufgetreten',
        'Beim Neugruppieren Ihrer Personen ist ein Fehler aufgetreten'),
    'The unnamed faces are grouped again on the next run of the background job. All the names stay.': (
        'Die unbenannten Gesichter werden beim nächsten Lauf der Hintergrundaufgabe neu gruppiert. Alle Namen bleiben erhalten.',
        'Die unbenannten Gesichter werden beim nächsten Lauf der Hintergrundaufgabe neu gruppiert. Alle Namen bleiben erhalten.'),
    'Only what you set by hand kept its name. The faces are grouped again on the next run of the background job.': (
        'Nur was du von Hand gesetzt hast, hat seinen Namen behalten. Die Gesichter werden beim nächsten Lauf der Hintergrundaufgabe neu gruppiert.',
        'Nur was Sie von Hand gesetzt haben, hat seinen Namen behalten. Die Gesichter werden beim nächsten Lauf der Hintergrundaufgabe neu gruppiert.'),
    'There was an error trying to delete your persons': (
        'Beim Löschen deiner Personen ist ein Fehler aufgetreten',
        'Beim Löschen Ihrer Personen ist ein Fehler aufgetreten'),
    'All persons were deleted. The faces are grouped again on the next run of the background job.': (
        'Alle Personen wurden gelöscht. Die Gesichter werden beim nächsten Lauf der Hintergrundaufgabe neu gruppiert.',
        'Alle Personen wurden gelöscht. Die Gesichter werden beim nächsten Lauf der Hintergrundaufgabe neu gruppiert.'),
    'Groups and names': ('Gruppen und Namen', 'Gruppen und Namen'),
    'Group the faces of your account again, or start over. Both only change your own account.': (
        'Gruppiere die Gesichter deines Kontos neu oder fang von vorne an. Beides ändert nur dein eigenes Konto.',
        'Gruppieren Sie die Gesichter Ihres Kontos neu oder fangen Sie von vorne an. Beides ändert nur Ihr eigenes Konto.'),
    'Group the persons again …': ('Personen neu gruppieren …', 'Personen neu gruppieren …'),
    'Delete all persons and assignments': ('Alle Personen und Zuordnungen löschen', 'Alle Personen und Zuordnungen löschen'),

    # Hiding keeps the name
    'The person is not listed any more, and its faces are not suggested. The name stays: under "Review ignored people" you can show it again.': (
        'Die Person wird nicht mehr aufgelistet, und ihre Gesichter werden nicht mehr vorgeschlagen. Der Name bleibt erhalten: Unter „Ignorierte Personen überprüfen“ kannst du sie wieder einblenden.',
        'Die Person wird nicht mehr aufgelistet, und ihre Gesichter werden nicht mehr vorgeschlagen. Der Name bleibt erhalten: Unter „Ignorierte Personen überprüfen“ können Sie sie wieder einblenden.'),
    'Hidden: {name}': ('Ausgeblendet: {name}', 'Ausgeblendet: {name}'),
    'All your persons are hidden': ('Alle deine Personen sind ausgeblendet', 'Alle Ihre Personen sind ausgeblendet'),
    'They keep their names. You can show them again under "Review ignored people".': (
        'Ihre Namen bleiben erhalten. Unter „Ignorierte Personen überprüfen“ kannst du sie wieder einblenden.',
        'Ihre Namen bleiben erhalten. Unter „Ignorierte Personen überprüfen“ können Sie sie wieder einblenden.'),
    'You hid this person. Save to show it again with this name, or give it another one.': (
        'Du hast diese Person ausgeblendet. Speichern blendet sie mit diesem Namen wieder ein, oder gib ihr einen anderen.',
        'Sie haben diese Person ausgeblendet. Speichern blendet sie mit diesem Namen wieder ein, oder geben Sie ihr einen anderen.'),
    # Existing strings the hint above refers to, so that it names the button as shown.
    'Review ignored people': ('Ignorierte Personen überprüfen', 'Ignorierte Personen überprüfen'),
    'Keep ignored': ('Weiter ignorieren', 'Weiter ignorieren'),
    'Add name': ('Name hinzufügen', 'Name hinzufügen'),

    # Backup: the dialogs that delete names
    'Write a backup into my files first': (
        'Vorher eine Sicherung in meine Dateien schreiben',
        'Vorher eine Sicherung in meine Dateien schreiben'),
    'Backup written: {file}': ('Sicherung geschrieben: {file}', 'Sicherung geschrieben: {file}'),
    'The backup is up to date: {file}': ('Die Sicherung ist aktuell: {file}', 'Die Sicherung ist aktuell: {file}'),
    'The backup could not be written. Nothing was changed.': (
        'Die Sicherung konnte nicht geschrieben werden. Es wurde nichts geändert.',
        'Die Sicherung konnte nicht geschrieben werden. Es wurde nichts geändert.'),
    ('A backup gave %n face of this group to {person}.', 'A backup gave %n faces of this group to {person}.'): (
        ('%n Gesicht aus dieser Gruppe wurde laut Sicherung {person} zugeordnet.', '%n Gesichter aus dieser Gruppe wurden laut Sicherung {person} zugeordnet.'),
        ('%n Gesicht aus dieser Gruppe wurde laut Sicherung {person} zugeordnet.', '%n Gesichter aus dieser Gruppe wurden laut Sicherung {person} zugeordnet.')),
    ('Is the one left {person} too?', 'Are the %n left {person} too?'): (
        ('Ist das übrige auch {person}?', 'Sind die übrigen %n auch {person}?'),
        ('Ist das übrige auch {person}?', 'Sind die übrigen %n auch {person}?')),

    # Backup: the section of the personal settings
    'Backup of the names': ('Sicherung der Namen', 'Sicherung der Namen'),
    'The backup cannot be shown right now.': (
        'Die Sicherung kann gerade nicht angezeigt werden.',
        'Die Sicherung kann gerade nicht angezeigt werden.'),
    'Switch the analysis on to import a backup.': (
        'Schalte die Analyse ein, um eine Sicherung zu importieren.',
        'Schalten Sie die Analyse ein, um eine Sicherung zu importieren.'),
    'A backup is a file with all the names and assignments of your account, in the folder "{folder}" of your files. With it you get the names back, after a new installation too.': (
        'Eine Sicherung ist eine Datei mit allen Namen und Zuordnungen deines Kontos, im Ordner „{folder}“ deiner Dateien. Mit ihr bekommst du die Namen zurück, auch nach einer Neuinstallation.',
        'Eine Sicherung ist eine Datei mit allen Namen und Zuordnungen Ihres Kontos, im Ordner „{folder}“ Ihrer Dateien. Mit ihr bekommen Sie die Namen zurück, auch nach einer Neuinstallation.'),
    'The setting could not be saved.': (
        'Die Einstellung konnte nicht gespeichert werden.',
        'Die Einstellung konnte nicht gespeichert werden.'),
    'Back up every night, when something changed': (
        'Jede Nacht sichern, wenn sich etwas geändert hat',
        'Jede Nacht sichern, wenn sich etwas geändert hat'),
    'The last seven automatic backups are kept, older ones are deleted.': (
        'Die letzten sieben automatischen Sicherungen bleiben, ältere werden gelöscht.',
        'Die letzten sieben automatischen Sicherungen bleiben, ältere werden gelöscht.'),
    'Last backup:': ('Letzte Sicherung:', 'Letzte Sicherung:'),
    'No backup yet.': ('Noch keine Sicherung.', 'Noch keine Sicherung.'),
    'Place in the backup': ('Stelle laut Sicherung', 'Stelle laut Sicherung'),
    'Face found now': ('Jetzt gefundenes Gesicht', 'Jetzt gefundenes Gesicht'),
    'Faces found now': ('Jetzt gefundene Gesichter', 'Jetzt gefundene Gesichter'),
    'The last backup, {file} of {date}, is no longer in your files.': (
        'Die letzte Sicherung, {file} vom {date}, ist nicht mehr in deinen Dateien.',
        'Die letzte Sicherung, {file} vom {date}, ist nicht mehr in Ihren Dateien.'),
    'Export now': ('Jetzt exportieren', 'Jetzt exportieren'),
    'Import …': ('Importieren …', 'Importieren …'),
    ('An import waits for the background job: %n assignment is applied on its next run.',
     'An import waits for the background job: %n assignments are applied on its next run.'): (
        ('Ein Import wartet auf den Hintergrundjob: %n Zuordnung wird bei seinem nächsten Lauf angewendet.',
         'Ein Import wartet auf den Hintergrundjob: %n Zuordnungen werden bei seinem nächsten Lauf angewendet.'),
        ('Ein Import wartet auf den Hintergrundjob: %n Zuordnung wird bei seinem nächsten Lauf angewendet.',
         'Ein Import wartet auf den Hintergrundjob: %n Zuordnungen werden bei seinem nächsten Lauf angewendet.')),
    ('%n applied', '%n applied'): (('%n übernommen', '%n übernommen'), ('%n übernommen', '%n übernommen')),
    ('%n were there already', '%n were there already'): (
        ('%n war schon da', '%n waren schon da'), ('%n war schon da', '%n waren schon da')),
    ('%n left out', '%n left out'): (('%n ausgelassen', '%n ausgelassen'), ('%n ausgelassen', '%n ausgelassen')),
    'Import of {file} on {date}:': ('Import von {file} am {date}:', 'Import von {file} am {date}:'),
    'What is still open': ('Was noch offen ist', 'Was noch offen ist'),
    ('%n conflict', '%n conflicts'): (('%n Konflikt', '%n Konflikte'), ('%n Konflikt', '%n Konflikte')),
    ('%n assignment to look at', '%n assignments to look at'): (
        ('%n Zuordnung zu prüfen', '%n Zuordnungen zu prüfen'), ('%n Zuordnung zu prüfen', '%n Zuordnungen zu prüfen')),
    ('%n face not found again', '%n faces not found again'): (
        ('%n Gesicht nicht wiedergefunden', '%n Gesichter nicht wiedergefunden'),
        ('%n Gesicht nicht wiedergefunden', '%n Gesichter nicht wiedergefunden')),
    ('%n assignment that never fits', '%n assignments that never fit'): (
        ('%n Zuordnung nicht verwendbar', '%n Zuordnungen nicht verwendbar'),
        ('%n Zuordnung nicht verwendbar', '%n Zuordnungen nicht verwendbar')),
    ('%n assignment waits for its photo', '%n assignments wait for their photos'): (
        ('%n Zuordnung wartet auf ihr Foto', '%n Zuordnungen warten auf ihre Fotos'),
        ('%n Zuordnung wartet auf ihr Foto', '%n Zuordnungen warten auf ihre Fotos')),
    'The face has another assignment by now. What you decided after the backup stays, unless you take the backup.': (
        'Das Gesicht hat inzwischen eine andere Zuordnung. Was du nach der Sicherung entschieden hast, bleibt, außer du übernimmst die Sicherung.',
        'Das Gesicht hat inzwischen eine andere Zuordnung. Was Sie nach der Sicherung entschieden haben, bleibt, außer Sie übernehmen die Sicherung.'),
    'The photo changed, or it is not certain which face is meant. Only you can tell.': (
        'Das Foto hat sich geändert, oder es ist nicht sicher, welches Gesicht gemeint ist. Das kannst nur du sagen.',
        'Das Foto hat sich geändert, oder es ist nicht sicher, welches Gesicht gemeint ist. Das können nur Sie sagen.'),
    'The analysis finds no face at the place. You can take the frame of the backup as a marking.': (
        'Die Analyse findet an der Stelle kein Gesicht. Du kannst den Rahmen der Sicherung als Markierung übernehmen.',
        'Die Analyse findet an der Stelle kein Gesicht. Sie können den Rahmen der Sicherung als Markierung übernehmen.'),
    'The photo has other dimensions now, it was cropped or scaled. These assignments are never used.': (
        'Das Foto hat jetzt andere Maße, es wurde beschnitten oder skaliert. Diese Zuordnungen werden nie verwendet.',
        'Das Foto hat jetzt andere Maße, es wurde beschnitten oder skaliert. Diese Zuordnungen werden nie verwendet.'),
    'They are applied as soon as their photo is analyzed, or is back.': (
        'Sie werden angewendet, sobald ihr Foto analysiert oder wieder da ist.',
        'Sie werden angewendet, sobald ihr Foto analysiert oder wieder da ist.'),
    'Show': ('Ansehen', 'Ansehen'),
    ('%n assignment has waited for more than 30 days.', '%n assignments have waited for more than 30 days.'): (
        ('%n Zuordnung wartet seit über 30 Tagen.', '%n Zuordnungen warten seit über 30 Tagen.'),
        ('%n Zuordnung wartet seit über 30 Tagen.', '%n Zuordnungen warten seit über 30 Tagen.')),
    ('%n assignment has waited for more than 30 days', '%n assignments have waited for more than 30 days'): (
        ('%n Zuordnung wartet seit über 30 Tagen', '%n Zuordnungen warten seit über 30 Tagen'),
        ('%n Zuordnung wartet seit über 30 Tagen', '%n Zuordnungen warten seit über 30 Tagen')),
    'Their photos are not there, or are not analyzed. Keep them if the photos come back, and you are not asked again.': (
        'Ihre Fotos sind nicht da oder nicht analysiert. Behalte sie, wenn die Fotos zurückkommen, dann wirst du nicht mehr gefragt.',
        'Ihre Fotos sind nicht da oder nicht analysiert. Behalten Sie sie, wenn die Fotos zurückkommen, dann werden Sie nicht mehr gefragt.'),
    'Keep': ('Behalten', 'Behalten'),
    'Discard': ('Verwerfen', 'Verwerfen'),
    ('Backup written: {file}, with %n assignment', 'Backup written: {file}, with %n assignments'): (
        ('Sicherung geschrieben: {file}, mit %n Zuordnung', 'Sicherung geschrieben: {file}, mit %n Zuordnungen'),
        ('Sicherung geschrieben: {file}, mit %n Zuordnung', 'Sicherung geschrieben: {file}, mit %n Zuordnungen')),
    'The backup could not be written.': (
        'Die Sicherung konnte nicht geschrieben werden.',
        'Die Sicherung konnte nicht geschrieben werden.'),
    'Discard what waits for long?': ('Lange Wartendes verwerfen?', 'Lange Wartendes verwerfen?'),
    ('The assignment that has waited for more than 30 days is discarded. If its photo comes back, it has no name.',
     'The %n assignments that have waited for more than 30 days are discarded. If their photos come back, they have no names.'): (
        ('Die Zuordnung, die seit über 30 Tagen wartet, wird verworfen. Kommt ihr Foto zurück, hat es keinen Namen.',
         'Die %n Zuordnungen, die seit über 30 Tagen warten, werden verworfen. Kommen ihre Fotos zurück, haben sie keine Namen.'),
        ('Die Zuordnung, die seit über 30 Tagen wartet, wird verworfen. Kommt ihr Foto zurück, hat es keinen Namen.',
         'Die %n Zuordnungen, die seit über 30 Tagen warten, werden verworfen. Kommen ihre Fotos zurück, haben sie keine Namen.')),
    'A backup file still holds them.': (
        'In einer Sicherungsdatei stehen sie weiterhin.',
        'In einer Sicherungsdatei stehen sie weiterhin.'),
    'That did not work.': ('Das hat nicht geklappt.', 'Das hat nicht geklappt.'),
    'That did not work: {error}': ('Das hat nicht geklappt: {error}', 'Das hat nicht geklappt: {error}'),

    # Backup: the import
    'Choose a backup': ('Sicherung auswählen', 'Sicherung auswählen'),
    'This file is not a backup of the names: {error}': (
        'Diese Datei ist keine Sicherung der Namen: {error}',
        'Diese Datei ist keine Sicherung der Namen: {error}'),
    'The backup holds no assignments.': (
        'Die Sicherung enthält keine Zuordnungen.',
        'Die Sicherung enthält keine Zuordnungen.'),
    'The backup could not be imported: {error}': (
        'Die Sicherung konnte nicht importiert werden: {error}',
        'Die Sicherung konnte nicht importiert werden: {error}'),
    'The backup is imported. Its assignments are applied on the next run of the background job, the others as soon as their photos are analyzed.': (
        'Die Sicherung ist importiert. Ihre Zuordnungen werden beim nächsten Lauf des Hintergrundjobs angewendet, die übrigen, sobald ihre Fotos analysiert sind.',
        'Die Sicherung ist importiert. Ihre Zuordnungen werden beim nächsten Lauf des Hintergrundjobs angewendet, die übrigen, sobald ihre Fotos analysiert sind.'),
    ('Backup of {date} with %n assignment.', 'Backup of {date} with %n assignments.'): (
        ('Sicherung vom {date} mit %n Zuordnung.', 'Sicherung vom {date} mit %n Zuordnungen.'),
        ('Sicherung vom {date} mit %n Zuordnung.', 'Sicherung vom {date} mit %n Zuordnungen.')),
    'It comes from another server: the photos are looked for by their path.': (
        'Sie stammt von einem anderen Server: Die Fotos werden über ihren Pfad gesucht.',
        'Sie stammt von einem anderen Server: Die Fotos werden über ihren Pfad gesucht.'),
    'It comes from the account {user}.': ('Sie stammt aus dem Konto {user}.', 'Sie stammt aus dem Konto {user}.'),
    ('%n entry makes no sense and is left out.', '%n entries make no sense and are left out.'): (
        ('%n Eintrag ergibt keinen Sinn und wird ausgelassen.', '%n Einträge ergeben keinen Sinn und werden ausgelassen.'),
        ('%n Eintrag ergibt keinen Sinn und wird ausgelassen.', '%n Einträge ergeben keinen Sinn und werden ausgelassen.')),
    ('%n can be applied now', '%n can be applied now'): (
        ('%n sofort anwendbar', '%n sofort anwendbar'), ('%n sofort anwendbar', '%n sofort anwendbar')),
    ('%n wait for their photo', '%n wait for their photos'): (
        ('%n wartet auf ihr Foto', '%n warten auf ihre Fotos'), ('%n wartet auf ihr Foto', '%n warten auf ihre Fotos')),
    ('%n to look at', '%n to look at'): (('%n zu prüfen', '%n zu prüfen'), ('%n zu prüfen', '%n zu prüfen')),
    ('%n never fit', '%n never fit'): (('%n nie verwendbar', '%n nie verwendbar'), ('%n nie verwendbar', '%n nie verwendbar')),
    ('All assignments (%n)', 'All assignments (%n)'): (
        ('Alle Zuordnungen (%n)', 'Alle Zuordnungen (%n)'), ('Alle Zuordnungen (%n)', 'Alle Zuordnungen (%n)')),
    ('Only those set by hand (%n)', 'Only those set by hand (%n)'): (
        ('Nur von Hand gesetzte (%n)', 'Nur von Hand gesetzte (%n)'), ('Nur von Hand gesetzte (%n)', 'Nur von Hand gesetzte (%n)')),
    'Faces you assigned, marked or took out of a person yourself.': (
        'Gesichter, die du selbst zugeordnet, markiert oder aus einer Person herausgenommen hast.',
        'Gesichter, die Sie selbst zugeordnet, markiert oder aus einer Person herausgenommen haben.'),
    'Whether a face is at the place is only seen when it is applied: the numbers are an estimate.': (
        'Ob an der Stelle ein Gesicht ist, zeigt sich erst beim Anwenden: Die Zahlen sind eine Schätzung.',
        'Ob an der Stelle ein Gesicht ist, zeigt sich erst beim Anwenden: Die Zahlen sind eine Schätzung.'),
    'Persons': ('Personen', 'Personen'),
    'A person with the name of one of yours becomes that person. You can type another name, or leave a person out.': (
        'Eine Person mit dem Namen einer deiner Personen wird zu dieser Person. Du kannst einen anderen Namen eintragen oder eine Person auslassen.',
        'Eine Person mit dem Namen einer Ihrer Personen wird zu dieser Person. Sie können einen anderen Namen eintragen oder eine Person auslassen.'),
    ('%n assignment', '%n assignments'): (('%n Zuordnung', '%n Zuordnungen'), ('%n Zuordnung', '%n Zuordnungen')),
    'Name of {person}': ('Name für {person}', 'Name für {person}'),
    'left out': ('ausgelassen', 'ausgelassen'),
    'existing person': ('vorhandene Person', 'vorhandene Person'),
    'new person': ('neue Person', 'neue Person'),
    'What you decided after the backup stays: the backup only fills the gaps.': (
        'Was du nach der Sicherung entschieden hast, bleibt: Die Sicherung füllt nur Lücken.',
        'Was Sie nach der Sicherung entschieden haben, bleibt: Die Sicherung füllt nur Lücken.'),
    'Import a backup': ('Sicherung importieren', 'Sicherung importieren'),
    'Import': ('Importieren', 'Importieren'),

    # Backup: the lists of what is open
    'taken out of a person': ('aus einer Person herausgenommen', 'aus einer Person herausgenommen'),
    '{person}, hidden': ('{person}, ausgeblendet', '{person}, ausgeblendet'),
    'hidden': ('ausgeblendet', 'ausgeblendet'),
    'ignored on its own': ('einzeln ignoriert', 'einzeln ignoriert'),
    '{person}, set by hand': ('{person}, von Hand', '{person}, von Hand'),
    'marked by hand, without a name': ('von Hand markiert, ohne Namen', 'von Hand markiert, ohne Namen'),
    'no name': ('ohne Namen', 'ohne Namen'),
    'The file changed since the backup.': (
        'Die Datei hat sich seit der Sicherung geändert.',
        'Die Datei hat sich seit der Sicherung geändert.'),
    'It is not certain the photo was turned the same way.': (
        'Es ist nicht sicher, dass das Foto gleich gedreht war.',
        'Es ist nicht sicher, dass das Foto gleich gedreht war.'),
    'Several faces are at the place.': ('An der Stelle sind mehrere Gesichter.', 'An der Stelle sind mehrere Gesichter.'),
    'Nothing is known about what the photo was like.': (
        'Über das Foto, wie es damals war, ist nichts bekannt.',
        'Über das Foto, wie es damals war, ist nichts bekannt.'),
    'The photo is not there': ('Das Foto ist nicht da', 'Das Foto ist nicht da'),
    'Show more': ('Mehr anzeigen', 'Mehr anzeigen'),
    'These have waited for more than 30 days: their photos are not there, or are not analyzed.': (
        'Diese warten seit über 30 Tagen: Ihre Fotos sind nicht da oder nicht analysiert.',
        'Diese warten seit über 30 Tagen: Ihre Fotos sind nicht da oder nicht analysiert.'),
    'Close': ('Schließen', 'Schließen'),
    'Nothing left here.': ('Hier ist nichts mehr offen.', 'Hier ist nichts mehr offen.'),
    'Backup:': ('Sicherung:', 'Sicherung:'),
    'Now:': ('Jetzt:', 'Jetzt:'),
    'unknown file': ('unbekannte Datei', 'unbekannte Datei'),
    'Take the backup': ('Sicherung übernehmen', 'Sicherung übernehmen'),
    'Take it': ('Übernehmen', 'Übernehmen'),
    'Face {number}': ('Gesicht {number}', 'Gesicht {number}'),
    'Take the frame as a marking': ('Rahmen als Markierung übernehmen', 'Rahmen als Markierung übernehmen'),
    'Keep it as it is': ('Jetzigen Stand behalten', 'Jetzigen Stand behalten'),
    'The list could not be loaded.': ('Die Liste konnte nicht geladen werden.', 'Die Liste konnte nicht geladen werden.'),
    'Take all with one face at the place': (
        'Alle mit einem Gesicht an der Stelle übernehmen',
        'Alle mit einem Gesicht an der Stelle übernehmen'),
    'Take all with one face at the place?': (
        'Alle mit einem Gesicht an der Stelle übernehmen?',
        'Alle mit einem Gesicht an der Stelle übernehmen?'),
    'Every assignment to look at for which exactly one face is at the place is taken, as if you took each one. The others stay in the list.': (
        'Jede zu prüfende Zuordnung, bei der genau ein Gesicht an der Stelle ist, wird übernommen, als hättest du sie einzeln übernommen. Die übrigen bleiben in der Liste.',
        'Jede zu prüfende Zuordnung, bei der genau ein Gesicht an der Stelle ist, wird übernommen, als hätten Sie sie einzeln übernommen. Die übrigen bleiben in der Liste.'),
    'Take them': ('Übernehmen', 'Übernehmen'),
    ('%n assignment taken.', '%n assignments taken.'): (
        ('%n Zuordnung übernommen.', '%n Zuordnungen übernommen.'), ('%n Zuordnung übernommen.', '%n Zuordnungen übernommen.')),
    'Keep all as they are': ('Bei allen den jetzigen Stand behalten', 'Bei allen den jetzigen Stand behalten'),
    'Keep all as they are?': ('Bei allen den jetzigen Stand behalten?', 'Bei allen den jetzigen Stand behalten?'),
    'Keep all': ('Alle behalten', 'Alle behalten'),
    'Discard all': ('Alle verwerfen', 'Alle verwerfen'),
    'Discard all?': ('Alle verwerfen?', 'Alle verwerfen?'),
    ('The %n conflict is discarded: the face keeps what it has now.', 'The %n conflicts are discarded: every face keeps what it has now.'): (
        ('Der %n Konflikt wird verworfen: Das Gesicht behält, was es jetzt hat.', 'Die %n Konflikte werden verworfen: Jedes Gesicht behält, was es jetzt hat.'),
        ('Der %n Konflikt wird verworfen: Das Gesicht behält, was es jetzt hat.', 'Die %n Konflikte werden verworfen: Jedes Gesicht behält, was es jetzt hat.')),
    ('The %n assignment of this list is discarded.', 'The %n assignments of this list are discarded.'): (
        ('Die %n Zuordnung dieser Liste wird verworfen.', 'Die %n Zuordnungen dieser Liste werden verworfen.'),
        ('Die %n Zuordnung dieser Liste wird verworfen.', 'Die %n Zuordnungen dieser Liste werden verworfen.')),

    # Backup: what the server refuses
    'The analysis is switched off': ('Die Analyse ist ausgeschaltet', 'Die Analyse ist ausgeschaltet'),
    'The file is not there': ('Die Datei ist nicht da', 'Die Datei ist nicht da'),
    'That is no file': ('Das ist keine Datei', 'Das ist keine Datei'),
    'The file is too big for a backup': ('Die Datei ist zu groß für eine Sicherung', 'Die Datei ist zu groß für eine Sicherung'),
    'This is no backup of Face Recognition': ('Das ist keine Sicherung von Face Recognition', 'Das ist keine Sicherung von Face Recognition'),
    'This backup was written by a newer version of Face Recognition': (
        'Diese Sicherung stammt von einer neueren Version von Face Recognition',
        'Diese Sicherung stammt von einer neueren Version von Face Recognition'),
    'This backup has no entries': ('Diese Sicherung hat keine Einträge', 'Diese Sicherung hat keine Einträge'),
    'This entry cannot be applied': ('Dieser Eintrag kann nicht angewendet werden', 'Dieser Eintrag kann nicht angewendet werden'),
    'The face is not on the photo': ('Das Gesicht ist nicht auf dem Foto', 'Das Gesicht ist nicht auf dem Foto'),
    'A face taken out of a person is not drawn again': (
        'Ein aus einer Person herausgenommenes Gesicht wird nicht neu eingezeichnet',
        'Ein aus einer Person herausgenommenes Gesicht wird nicht neu eingezeichnet'),
    'Nothing says where the face was': ('Es ist nicht bekannt, wo das Gesicht war', 'Es ist nicht bekannt, wo das Gesicht war'),

    # Older texts of the fork in the personal settings
    'There was an error trying to change the analysis state': (
        'Der Zustand der Analyse konnte nicht geändert werden',
        'Der Zustand der Analyse konnte nicht geändert werden'),
    "You don't have more people to recognize.": ('Es gibt keine weiteren Personen zu erkennen.', 'Es gibt keine weiteren Personen zu erkennen.'),
    'You dont have more people to recognize.': ('Es gibt keine weiteren Personen zu erkennen.', 'Es gibt keine weiteren Personen zu erkennen.'),
    'You no longer have people ignored': ('Es gibt keine ignorierten Personen mehr', 'Es gibt keine ignorierten Personen mehr'),
    'Review face groups': ('Gesichtsgruppen überprüfen', 'Gesichtsgruppen überprüfen'),
    'Find similar clusters': ('Ähnliche Gruppen suchen', 'Ähnliche Gruppen suchen'),
    'Looking for similar clusters…': ('Ähnliche Gruppen werden gesucht …', 'Ähnliche Gruppen werden gesucht …'),
    'No other clusters look like this one.': ('Keine andere Gruppe sieht so aus.', 'Keine andere Gruppe sieht so aus.'),
    'Unknown person': ('Unbekannte Person', 'Unbekannte Person'),
    'This is the same person': ('Das ist dieselbe Person', 'Das ist dieselbe Person'),
    'Same person': ('Dieselbe Person', 'Dieselbe Person'),
    'This is a different person': ('Das ist eine andere Person', 'Das ist eine andere Person'),
    'Different person': ('Andere Person', 'Andere Person'),
    'Review people found': ('Gefundene Personen überprüfen', 'Gefundene Personen überprüfen'),
    'There was an error looking for similar clusters': (
        'Ähnliche Gruppen konnten nicht gesucht werden',
        'Ähnliche Gruppen konnten nicht gesucht werden'),
    'There was an error accepting the suggestion': (
        'Der Vorschlag konnte nicht übernommen werden',
        'Der Vorschlag konnte nicht übernommen werden'),
    'There was an error rejecting the suggestion': (
        'Der Vorschlag konnte nicht abgelehnt werden',
        'Der Vorschlag konnte nicht abgelehnt werden'),
    'Other clusters that may also be {name}': ('Andere Gruppen, die auch {name} sein könnten', 'Andere Gruppen, die auch {name} sein könnten'),
    ('%n image pending for the fast pass', '%n images pending for the fast pass'): (
        ('%n Bild wartet auf den schnellen Durchlauf', '%n Bilder warten auf den schnellen Durchlauf'),
        ('%n Bild wartet auf den schnellen Durchlauf', '%n Bilder warten auf den schnellen Durchlauf')),
    'Skip for now': ('Vorerst überspringen', 'Vorerst überspringen'),
    # Stage 3: changing the model
    'Previous model: {model}. Its data stays until you delete it, so that switching back finds everything: {images} photos.': (
        'Vorheriges Modell: {model}. Seine Daten bleiben, bis du sie löschst, damit beim Zurückwechseln alles da ist: {images} Fotos.',
        'Vorheriges Modell: {model}. Seine Daten bleiben, bis Sie sie löschen, damit beim Zurückwechseln alles da ist: {images} Fotos.'),
    'The names come along into the current model photo by photo, as it analyzes them: {analyzed} of {total} photos. Once it is through, you can delete the data of the previous model here.': (
        'Die Namen kommen Foto für Foto ins aktuelle Modell mit, sobald es die Fotos analysiert: {analyzed} von {total} Fotos. Wenn es durch ist, kannst du hier die Daten des vorherigen Modells löschen.',
        'Die Namen kommen Foto für Foto ins aktuelle Modell mit, sobald es die Fotos analysiert: {analyzed} von {total} Fotos. Wenn es durch ist, können Sie hier die Daten des vorherigen Modells löschen.'),
    'The current model analyzed all photos, and the names came along. Whatever still waits for the user is in the personal settings of each account.': (
        'Das aktuelle Modell hat alle Fotos analysiert, und die Namen sind mitgekommen. Was noch auf eine Entscheidung wartet, steht in den persönlichen Einstellungen des jeweiligen Kontos.',
        'Das aktuelle Modell hat alle Fotos analysiert, und die Namen sind mitgekommen. Was noch auf eine Entscheidung wartet, steht in den persönlichen Einstellungen des jeweiligen Kontos.'),
    'Delete the data of the previous model …': ('Daten des vorherigen Modells löschen …', 'Daten des vorherigen Modells löschen …'),
    'Delete the data of the previous model?': ('Daten des vorherigen Modells löschen?', 'Daten des vorherigen Modells löschen?'),
    'The faces and groups of model {model} are deleted in every account, with the names given there. The current model keeps its own, names included.': (
        'Die Gesichter und Gruppen von Modell {model} werden in allen Konten gelöscht, mit den dort vergebenen Namen. Das aktuelle Modell behält seine eigenen, samt Namen.',
        'Die Gesichter und Gruppen von Modell {model} werden in allen Konten gelöscht, mit den dort vergebenen Namen. Das aktuelle Modell behält seine eigenen, samt Namen.'),
    'Switching back to it afterwards means analyzing all photos again.': (
        'Wer danach zu diesem Modell zurückwechselt, muss alle Fotos neu analysieren lassen.',
        'Wer danach zu diesem Modell zurückwechselt, muss alle Fotos neu analysieren lassen.'),
    'The data of the previous model could not be deleted.': (
        'Die Daten des vorherigen Modells konnten nicht gelöscht werden.',
        'Die Daten des vorherigen Modells konnten nicht gelöscht werden.'),
    'The data of the previous model is deleted.': ('Die Daten des vorherigen Modells sind gelöscht.', 'Die Daten des vorherigen Modells sind gelöscht.'),
    'The names from the previous model are being carried over: {analyzed} of {total} photos are analyzed with the new model.': (
        'Die Namen aus dem vorherigen Modell werden übernommen: {analyzed} von {total} Fotos sind mit dem neuen Modell analysiert.',
        'Die Namen aus dem vorherigen Modell werden übernommen: {analyzed} von {total} Fotos sind mit dem neuen Modell analysiert.'),
    'Carried over from the previous model on {date}:': ('Aus dem vorherigen Modell übernommen am {date}:', 'Aus dem vorherigen Modell übernommen am {date}:'),
    'The names from the previous model are being carried over': (
        'Die Namen aus dem vorherigen Modell werden übernommen',
        'Die Namen aus dem vorherigen Modell werden übernommen'),
    '{analyzed} of {total} photos are analyzed with the new model. The names come along photo by photo.': (
        '{analyzed} von {total} Fotos sind mit dem neuen Modell analysiert. Die Namen kommen Foto für Foto mit.',
        '{analyzed} von {total} Fotos sind mit dem neuen Modell analysiert. Die Namen kommen Foto für Foto mit.'),
    # Stage 4: the names in the photos
    'Names in the photos': ('Namen in den Fotos', 'Namen in den Fotos'),
    'This setting cannot be shown right now.': ('Diese Einstellung kann gerade nicht angezeigt werden.', 'Diese Einstellung kann gerade nicht angezeigt werden.'),
    'Writes the names of your persons into your photos as XMP, the standard that photo programs such as digiKam, Lightroom, darktable or Immich read. So the names stay with the photos, also without this app. Only named persons that are not hidden are written, and only into the photos in your own files.': (
        'Schreibt die Namen deiner Personen als XMP in deine Fotos. Das ist der Standard, den Fotoprogramme wie digiKam, Lightroom, darktable oder Immich lesen. So bleiben die Namen bei den Fotos, auch ohne diese App. Geschrieben werden nur benannte Personen, die nicht ausgeblendet sind, und nur in die Fotos in deinen eigenen Dateien.',
        'Schreibt die Namen Ihrer Personen als XMP in Ihre Fotos. Das ist der Standard, den Fotoprogramme wie digiKam, Lightroom, darktable oder Immich lesen. So bleiben die Namen bei den Fotos, auch ohne diese App. Geschrieben werden nur benannte Personen, die nicht ausgeblendet sind, und nur in die Fotos in Ihren eigenen Dateien.'),
    'Switch the analysis on to write the names into your photos.': (
        'Schalte die Analyse ein, um die Namen in deine Fotos zu schreiben.',
        'Schalten Sie die Analyse ein, um die Namen in Ihre Fotos zu schreiben.'),
    'Off': ('Aus', 'Aus'),
    'Nothing is written into your photos.': ('In deine Fotos wird nichts geschrieben.', 'In Ihre Fotos wird nichts geschrieben.'),
    'Into a sidecar file': ('In eine Begleitdatei', 'In eine Begleitdatei'),
    'Next to every photo a small file with the same name and .xmp at the end, for example photo.jpg.xmp. The photos stay as they are.': (
        'Neben jedem Foto eine kleine Datei mit demselben Namen und .xmp am Ende, zum Beispiel foto.jpg.xmp. Die Fotos bleiben, wie sie sind.',
        'Neben jedem Foto eine kleine Datei mit demselben Namen und .xmp am Ende, zum Beispiel foto.jpg.xmp. Die Fotos bleiben, wie sie sind.'),
    'Into the photo file': ('In die Fotodatei', 'In die Fotodatei'),
    'Into the JPEG files themselves, so that the names go wherever the photo goes. Other formats get a sidecar file. The photos are saved again.': (
        'In die JPEG-Dateien selbst, damit die Namen überall mitgehen, wohin das Foto geht. Andere Formate bekommen eine Begleitdatei. Die Fotos werden dafür neu gespeichert.',
        'In die JPEG-Dateien selbst, damit die Namen überall mitgehen, wohin das Foto geht. Andere Formate bekommen eine Begleitdatei. Die Fotos werden dafür neu gespeichert.'),
    'Write the names into the photo files?': ('Namen in die Fotodateien schreiben?', 'Namen in die Fotodateien schreiben?'),
    'Your JPEG photos are saved again with the names in them. The picture stays the same, byte for byte: only the XMP in the file changes. Other formats get a sidecar file.': (
        'Deine JPEG-Fotos werden mit den Namen darin neu gespeichert. Das Bild selbst bleibt Byte für Byte gleich, nur die XMP-Daten in der Datei ändern sich. Andere Formate bekommen eine Begleitdatei.',
        'Ihre JPEG-Fotos werden mit den Namen darin neu gespeichert. Das Bild selbst bleibt Byte für Byte gleich, nur die XMP-Daten in der Datei ändern sich. Andere Formate bekommen eine Begleitdatei.'),
    'The sync clients on your computers and phones download every changed photo again.': (
        'Die Sync-Clients auf deinen Computern und Handys laden jedes geänderte Foto neu herunter.',
        'Die Sync-Clients auf Ihren Computern und Handys laden jedes geänderte Foto neu herunter.'),
    'Nextcloud keeps the previous version of every changed photo, until old versions are cleaned up. That takes space.': (
        'Nextcloud behält von jedem geänderten Foto die vorherige Version, bis alte Versionen aufgeräumt werden. Das braucht Speicherplatz.',
        'Nextcloud behält von jedem geänderten Foto die vorherige Version, bis alte Versionen aufgeräumt werden. Das braucht Speicherplatz.'),
    'Whenever a name changes, the photo is saved again.': (
        'Jedes Mal, wenn sich ein Name ändert, wird das Foto neu gespeichert.',
        'Jedes Mal, wenn sich ein Name ändert, wird das Foto neu gespeichert.'),
    'Write into the photos': ('In die Fotos schreiben', 'In die Fotos schreiben'),
    'Move the names into sidecar files?': ('Namen in Begleitdateien verschieben?', 'Namen in Begleitdateien verschieben?'),
    'The names are taken out of the photo files and written into a sidecar file next to each photo. Every photo is saved once more, with what other programs wrote in it kept.': (
        'Die Namen werden aus den Fotodateien entfernt und in eine Begleitdatei neben jedem Foto geschrieben. Jedes Foto wird dafür noch einmal gespeichert, was andere Programme hineingeschrieben haben, bleibt erhalten.',
        'Die Namen werden aus den Fotodateien entfernt und in eine Begleitdatei neben jedem Foto geschrieben. Jedes Foto wird dafür noch einmal gespeichert, was andere Programme hineingeschrieben haben, bleibt erhalten.'),
    'Move into sidecar files': ('In Begleitdateien verschieben', 'In Begleitdateien verschieben'),
    'Stop writing the names?': ('Namen nicht mehr schreiben?', 'Namen nicht mehr schreiben?'),
    'Leave the names in the photos': ('Namen in den Fotos lassen', 'Namen in den Fotos lassen'),
    'Nothing is changed in your photos. Names you change from now on are not written any more.': (
        'An deinen Fotos wird nichts geändert. Namen, die du ab jetzt änderst, werden nicht mehr geschrieben.',
        'An Ihren Fotos wird nichts geändert. Namen, die Sie ab jetzt ändern, werden nicht mehr geschrieben.'),
    'Take the names out of the photos': ('Namen aus den Fotos entfernen', 'Namen aus den Fotos entfernen'),
    'Only what this app wrote is taken out, what other programs wrote stays. Every photo is saved again.': (
        'Entfernt wird nur, was diese App geschrieben hat, was andere Programme geschrieben haben, bleibt. Jedes Foto wird neu gespeichert.',
        'Entfernt wird nur, was diese App geschrieben hat, was andere Programme geschrieben haben, bleibt. Jedes Foto wird neu gespeichert.'),
    'Only what this app wrote is taken out, what other programs wrote stays. Sidecar files this app made are deleted.': (
        'Entfernt wird nur, was diese App geschrieben hat, was andere Programme geschrieben haben, bleibt. Begleitdateien, die diese App angelegt hat, werden gelöscht.',
        'Entfernt wird nur, was diese App geschrieben hat, was andere Programme geschrieben haben, bleibt. Begleitdateien, die diese App angelegt hat, werden gelöscht.'),
    'Take the names out of the photos?': ('Namen aus den Fotos entfernen?', 'Namen aus den Fotos entfernen?'),
    'Take them out': ('Entfernen', 'Entfernen'),
    'Saved. The background job writes the names on its next runs.': (
        'Gespeichert. Der Hintergrundjob schreibt die Namen bei seinen nächsten Läufen.',
        'Gespeichert. Der Hintergrundjob schreibt die Namen bei seinen nächsten Läufen.'),
    'Saved. The background job takes the names out on its next runs.': (
        'Gespeichert. Der Hintergrundjob entfernt die Namen bei seinen nächsten Läufen.',
        'Gespeichert. Der Hintergrundjob entfernt die Namen bei seinen nächsten Läufen.'),
    'Saved.': ('Gespeichert.', 'Gespeichert.'),
    'Names that are deleted are also taken out of your photos, where this app wrote them.': (
        'Gelöschte Namen werden auch aus deinen Fotos entfernt, wo diese App sie hineingeschrieben hat.',
        'Gelöschte Namen werden auch aus Ihren Fotos entfernt, wo diese App sie hineingeschrieben hat.'),
    'The names are also taken out of your photos, where this app wrote them. What other programs wrote stays.': (
        'Die Namen werden auch aus deinen Fotos entfernt, wo diese App sie hineingeschrieben hat. Was andere Programme geschrieben haben, bleibt.',
        'Die Namen werden auch aus Ihren Fotos entfernt, wo diese App sie hineingeschrieben hat. Was andere Programme geschrieben haben, bleibt.'),
    'The names written into your photos stay there.': (
        'Die Namen, die in deine Fotos geschrieben wurden, bleiben dort.',
        'Die Namen, die in Ihre Fotos geschrieben wurden, bleiben dort.'),
    ('%n photo is not in your own files: shared with you, or on an external storage.', '%n photos are not in your own files: shared with you, or on an external storage.'): (
        ('%n Foto liegt nicht in deinen eigenen Dateien: mit dir geteilt oder auf einem externen Speicher.', '%n Fotos liegen nicht in deinen eigenen Dateien: mit dir geteilt oder auf einem externen Speicher.'),
        ('%n Foto liegt nicht in Ihren eigenen Dateien: mit Ihnen geteilt oder auf einem externen Speicher.', '%n Fotos liegen nicht in Ihren eigenen Dateien: mit Ihnen geteilt oder auf einem externen Speicher.')),
    ('%n photo has other dimensions than when it was analyzed.', '%n photos have other dimensions than when they were analyzed.'): (
        ('%n Foto hat andere Maße als bei der Analyse.', '%n Fotos haben andere Maße als bei der Analyse.'),
        ('%n Foto hat andere Maße als bei der Analyse.', '%n Fotos haben andere Maße als bei der Analyse.')),
    ('%n photo or its sidecar file holds XMP that cannot be read.', '%n photos or their sidecar files hold XMP that cannot be read.'): (
        ('Bei %n Foto lassen sich die XMP-Daten im Foto oder in der Begleitdatei nicht lesen.', 'Bei %n Fotos lassen sich die XMP-Daten im Foto oder in der Begleitdatei nicht lesen.'),
        ('Bei %n Foto lassen sich die XMP-Daten im Foto oder in der Begleitdatei nicht lesen.', 'Bei %n Fotos lassen sich die XMP-Daten im Foto oder in der Begleitdatei nicht lesen.')),
    ('%n photo has face regions of another program, measured on another size of the picture.', '%n photos have face regions of another program, measured on another size of the picture.'): (
        ('%n Foto hat Gesichtsbereiche eines anderen Programms, gemessen an einer anderen Bildgröße.', '%n Fotos haben Gesichtsbereiche eines anderen Programms, gemessen an einer anderen Bildgröße.'),
        ('%n Foto hat Gesichtsbereiche eines anderen Programms, gemessen an einer anderen Bildgröße.', '%n Fotos haben Gesichtsbereiche eines anderen Programms, gemessen an einer anderen Bildgröße.')),
    ('%n photo would hold more XMP than a JPEG file can.', '%n photos would hold more XMP than a JPEG file can.'): (
        ('%n Foto würde mehr XMP-Daten enthalten, als in eine JPEG-Datei passen.', '%n Fotos würden mehr XMP-Daten enthalten, als in eine JPEG-Datei passen.'),
        ('%n Foto würde mehr XMP-Daten enthalten, als in eine JPEG-Datei passen.', '%n Fotos würden mehr XMP-Daten enthalten, als in eine JPEG-Datei passen.')),
    ('%n photo is gone.', '%n photos are gone.'): (
        ('%n Foto ist nicht mehr da.', '%n Fotos sind nicht mehr da.'),
        ('%n Foto ist nicht mehr da.', '%n Fotos sind nicht mehr da.')),
    ('%n photo could not be written right now and is tried again.', '%n photos could not be written right now and are tried again.'): (
        ('%n Foto konnte gerade nicht geschrieben werden und wird erneut versucht.', '%n Fotos konnten gerade nicht geschrieben werden und werden erneut versucht.'),
        ('%n Foto konnte gerade nicht geschrieben werden und wird erneut versucht.', '%n Fotos konnten gerade nicht geschrieben werden und werden erneut versucht.')),
    ('The names are in %n photo now.', 'The names are in %n photos now.'): (
        ('Die Namen stehen jetzt in %n Foto.', 'Die Namen stehen jetzt in %n Fotos.'),
        ('Die Namen stehen jetzt in %n Foto.', 'Die Namen stehen jetzt in %n Fotos.')),
    ('The names this app wrote are taken out of %n photo. What other programs wrote stays.', 'The names this app wrote are taken out of %n photos. What other programs wrote stays.'): (
        ('Die Namen, die diese App geschrieben hat, werden aus %n Foto entfernt. Was andere Programme geschrieben haben, bleibt.', 'Die Namen, die diese App geschrieben hat, werden aus %n Fotos entfernt. Was andere Programme geschrieben haben, bleibt.'),
        ('Die Namen, die diese App geschrieben hat, werden aus %n Foto entfernt. Was andere Programme geschrieben haben, bleibt.', 'Die Namen, die diese App geschrieben hat, werden aus %n Fotos entfernt. Was andere Programme geschrieben haben, bleibt.')),
    ('The names are taken out of %n photo on the next runs of the background job.', 'The names are taken out of %n photos on the next runs of the background job.'): (
        ('Die Namen werden bei den nächsten Läufen des Hintergrundjobs aus %n Foto entfernt.', 'Die Namen werden bei den nächsten Läufen des Hintergrundjobs aus %n Fotos entfernt.'),
        ('Die Namen werden bei den nächsten Läufen des Hintergrundjobs aus %n Foto entfernt.', 'Die Namen werden bei den nächsten Läufen des Hintergrundjobs aus %n Fotos entfernt.')),
    ('The names are in %n photo.', 'The names are in %n photos.'): (
        ('Die Namen stehen in %n Foto.', 'Die Namen stehen in %n Fotos.'),
        ('Die Namen stehen in %n Foto.', 'Die Namen stehen in %n Fotos.')),
    ('%n photo is written on the next runs of the background job.', '%n photos are written on the next runs of the background job.'): (
        ('%n Foto wird bei den nächsten Läufen des Hintergrundjobs geschrieben.', '%n Fotos werden bei den nächsten Läufen des Hintergrundjobs geschrieben.'),
        ('%n Foto wird bei den nächsten Läufen des Hintergrundjobs geschrieben.', '%n Fotos werden bei den nächsten Läufen des Hintergrundjobs geschrieben.')),
    ('%n photo waits for its analysis, or for you to look at it under the backup.', '%n photos wait for their analysis, or for you to look at them under the backup.'): (
        ('%n Foto wartet auf seine Analyse oder darauf, dass du es unter „Sicherung der Namen“ ansiehst.', '%n Fotos warten auf ihre Analyse oder darauf, dass du sie unter „Sicherung der Namen“ ansiehst.'),
        ('%n Foto wartet auf seine Analyse oder darauf, dass Sie es unter „Sicherung der Namen“ ansehen.', '%n Fotos warten auf ihre Analyse oder darauf, dass Sie sie unter „Sicherung der Namen“ ansehen.')),
    ('%n photo is left out: it is not known how it is turned (HEIC photos, for example).', '%n photos are left out: it is not known how they are turned (HEIC photos, for example).'): (
        ('%n Foto wird ausgelassen: Es ist nicht bekannt, wie es gedreht ist (zum Beispiel HEIC-Fotos).', '%n Fotos werden ausgelassen: Es ist nicht bekannt, wie sie gedreht sind (zum Beispiel HEIC-Fotos).'),
        ('%n Foto wird ausgelassen: Es ist nicht bekannt, wie es gedreht ist (zum Beispiel HEIC-Fotos).', '%n Fotos werden ausgelassen: Es ist nicht bekannt, wie sie gedreht sind (zum Beispiel HEIC-Fotos).')),
    ('The names are still in %n photo, from before.', 'The names are still in %n photos, from before.'): (
        ('Die Namen stehen noch von früher in %n Foto.', 'Die Namen stehen noch von früher in %n Fotos.'),
        ('Die Namen stehen noch von früher in %n Foto.', 'Die Namen stehen noch von früher in %n Fotos.')),
    ('The names could not be taken out of %n photo: its XMP or its sidecar file cannot be read any more.', 'The names could not be taken out of %n photos: their XMP or their sidecar files cannot be read any more.'): (
        ('Aus %n Foto ließen sich die Namen nicht entfernen: Seine XMP-Daten oder seine Begleitdatei lassen sich nicht mehr lesen.', 'Aus %n Fotos ließen sich die Namen nicht entfernen: Ihre XMP-Daten oder Begleitdateien lassen sich nicht mehr lesen.'),
        ('Aus %n Foto ließen sich die Namen nicht entfernen: Seine XMP-Daten oder seine Begleitdatei lassen sich nicht mehr lesen.', 'Aus %n Fotos ließen sich die Namen nicht entfernen: Ihre XMP-Daten oder Begleitdateien lassen sich nicht mehr lesen.')),
    ('The names could not be taken out of %n photo.', 'The names could not be taken out of %n photos.'): (
        ('Aus %n Foto ließen sich die Namen nicht entfernen.', 'Aus %n Fotos ließen sich die Namen nicht entfernen.'),
        ('Aus %n Foto ließen sich die Namen nicht entfernen.', 'Aus %n Fotos ließen sich die Namen nicht entfernen.')),

    # Shared photos: managing them oneself, the names of the other account, letting it correct
    'Shared photos': ('Geteilte Fotos', 'Geteilte Fotos'),
    ('Shown are the faces of the account of {users}, not your own.', 'Shown are the faces of the accounts of {users}, not your own.'): (
        ('Angezeigt werden die Gesichter aus dem Konto von {users}, nicht deine eigenen.', 'Angezeigt werden die Gesichter aus den Konten von {users}, nicht deine eigenen.'),
        ('Angezeigt werden die Gesichter aus dem Konto von {users}, nicht Ihre eigenen.', 'Angezeigt werden die Gesichter aus den Konten von {users}, nicht Ihre eigenen.')),
    ('This photo and its faces come from the account of {users}.', 'This photo and its faces come from the accounts of {users}.'): (
        ('Dieses Foto und seine Gesichter kommen aus dem Konto von {users}.', 'Dieses Foto und seine Gesichter kommen aus den Konten von {users}.'),
        ('Dieses Foto und seine Gesichter kommen aus dem Konto von {users}.', 'Dieses Foto und seine Gesichter kommen aus den Konten von {users}.')),
    'Unnamed person': ('Unbenannte Person', 'Unbenannte Person'),
    'On a photo another account shares with you, you see the persons of that account, and cannot change them. Here you choose whether that stays so.': (
        'Auf einem Foto, das ein anderes Konto mit dir teilt, siehst du die Personen dieses Kontos und kannst sie nicht ändern. Hier legst du fest, ob das so bleibt.',
        'Auf einem Foto, das ein anderes Konto mit Ihnen teilt, sehen Sie die Personen dieses Kontos und können sie nicht ändern. Hier legen Sie fest, ob das so bleibt.'),
    'Switch the analysis on to use these settings.': (
        'Schalte die Analyse ein, um diese Einstellungen zu nutzen.',
        'Schalten Sie die Analyse ein, um diese Einstellungen zu nutzen.'),
    'Manage the faces on photos shared with me myself': (
        'Gesichter auf mit mir geteilten Fotos selbst verwalten',
        'Gesichter auf mit mir geteilten Fotos selbst verwalten'),
    'The administrator switched this on for every account: the photos shared with you are analyzed like your own.': (
        'Die Administration hat das für alle Konten eingeschaltet: Mit dir geteilte Fotos werden wie deine eigenen analysiert.',
        'Die Administration hat das für alle Konten eingeschaltet: Mit Ihnen geteilte Fotos werden wie Ihre eigenen analysiert.'),
    'The photos shared with you are analyzed like your own: the faces on them are yours, to name, merge and correct, and they go to your own persons. Nothing changes for the account that shares them. The names it gave are shown to you as proposals.': (
        'Mit dir geteilte Fotos werden wie deine eigenen analysiert: Die Gesichter darauf gehören dir, du kannst sie benennen, zusammenführen und korrigieren, und sie kommen zu deinen eigenen Personen. Für das Konto, das sie teilt, ändert sich nichts. Die Namen, die es vergeben hat, werden dir als Vorschläge angezeigt.',
        'Mit Ihnen geteilte Fotos werden wie Ihre eigenen analysiert: Die Gesichter darauf gehören Ihnen, Sie können sie benennen, zusammenführen und korrigieren, und sie kommen zu Ihren eigenen Personen. Für das Konto, das sie teilt, ändert sich nichts. Die Namen, die es vergeben hat, werden Ihnen als Vorschläge angezeigt.'),
    'Saved. The background job looks for the photos shared with you on its next run.': (
        'Gespeichert. Der Hintergrundjob sucht beim nächsten Lauf nach den mit dir geteilten Fotos.',
        'Gespeichert. Der Hintergrundjob sucht beim nächsten Lauf nach den mit Ihnen geteilten Fotos.'),
    'Saved. The background job takes the faces of the shared photos out on its next run.': (
        'Gespeichert. Der Hintergrundjob entfernt die Gesichter der geteilten Fotos beim nächsten Lauf.',
        'Gespeichert. Der Hintergrundjob entfernt die Gesichter der geteilten Fotos beim nächsten Lauf.'),
    'Let the accounts I share photos with correct my faces on them': (
        'Konten, mit denen ich Fotos teile, dürfen meine Gesichter darauf korrigieren',
        'Konten, mit denen ich Fotos teile, dürfen meine Gesichter darauf korrigieren'),
    'Who may change a photo you can both see can say who a face of yours on it is, or take a wrong name away. Always a single face, never a whole person.': (
        'Wer ein Foto ändern darf, das ihr beide seht, kann sagen, wer ein Gesicht von dir darauf ist, oder einen falschen Namen entfernen. Immer nur ein einzelnes Gesicht, nie eine ganze Person.',
        'Wer ein Foto ändern darf, das Sie beide sehen, kann sagen, wer ein Gesicht von Ihnen darauf ist, oder einen falschen Namen entfernen. Immer nur ein einzelnes Gesicht, nie eine ganze Person.'),
    'Stop managing the shared photos yourself?': (
        'Geteilte Fotos nicht mehr selbst verwalten?',
        'Geteilte Fotos nicht mehr selbst verwalten?'),
    'The faces of the photos shared with you are taken out of your persons on the next run of the background job. What you decided about them is remembered, and comes back if you switch this on again.': (
        'Die Gesichter der mit dir geteilten Fotos werden beim nächsten Lauf des Hintergrundjobs aus deinen Personen entfernt. Was du zu ihnen entschieden hast, wird gemerkt und kommt zurück, wenn du das wieder einschaltest.',
        'Die Gesichter der mit Ihnen geteilten Fotos werden beim nächsten Lauf des Hintergrundjobs aus Ihren Personen entfernt. Was Sie zu ihnen entschieden haben, wird gemerkt und kommt zurück, wenn Sie das wieder einschalten.'),
    'Your own photos, and the photos you share with others, stay as they are.': (
        'Deine eigenen Fotos und die Fotos, die du mit anderen teilst, bleiben, wie sie sind.',
        'Ihre eigenen Fotos und die Fotos, die Sie mit anderen teilen, bleiben, wie sie sind.'),
    'Stop': ('Beenden', 'Beenden'),
    'Let others correct your faces?': (
        'Andere deine Gesichter korrigieren lassen?',
        'Andere Ihre Gesichter korrigieren lassen?'),
    'Everybody who may change a photo you can both see can then say who a face of yours on that photo is, or that it is not who you said. That changes your persons: a name somebody else gives is a name in your account.': (
        'Alle, die ein Foto ändern dürfen, das ihr beide seht, können dann sagen, wer ein Gesicht von dir auf diesem Foto ist, oder dass es nicht die Person ist, die du angegeben hast. Das ändert deine Personen: Ein Name, den jemand anderes vergibt, ist ein Name in deinem Konto.',
        'Alle, die ein Foto ändern dürfen, das Sie beide sehen, können dann sagen, wer ein Gesicht von Ihnen auf diesem Foto ist, oder dass es nicht die Person ist, die Sie angegeben haben. Das ändert Ihre Personen: Ein Name, den jemand anderes vergibt, ist ein Name in Ihrem Konto.'),
    'It is always a single face, never a whole person, and never a photo they cannot change themselves. You can switch it off at any time; what was corrected until then stays.': (
        'Es ist immer ein einzelnes Gesicht, nie eine ganze Person und nie ein Foto, das sie selbst nicht ändern dürfen. Du kannst das jederzeit ausschalten; was bis dahin korrigiert wurde, bleibt.',
        'Es ist immer ein einzelnes Gesicht, nie eine ganze Person und nie ein Foto, das sie selbst nicht ändern dürfen. Sie können das jederzeit ausschalten; was bis dahin korrigiert wurde, bleibt.'),
    'Allow': ('Erlauben', 'Erlauben'),
    'A face of the account of {user}, not one of yours.': (
        'Ein Gesicht aus dem Konto von {user}, keines von deinen.',
        'Ein Gesicht aus dem Konto von {user}, keines von Ihren.'),
    '{user} lets you correct it. What you save here changes the persons of that account, for this face only.': (
        '{user} erlaubt dir, es zu korrigieren. Was du hier speicherst, ändert die Personen dieses Kontos, nur für dieses Gesicht.',
        '{user} erlaubt Ihnen, es zu korrigieren. Was Sie hier speichern, ändert die Personen dieses Kontos, nur für dieses Gesicht.'),
    'You cannot correct it, since you are not allowed to change this photo.': (
        'Du kannst es nicht korrigieren, weil du dieses Foto nicht ändern darfst.',
        'Sie können es nicht korrigieren, weil Sie dieses Foto nicht ändern dürfen.'),
    'You cannot correct it. {user} can allow that in the personal settings, under "Shared photos".': (
        'Du kannst es nicht korrigieren. {user} kann das in den persönlichen Einstellungen unter „Geteilte Fotos“ erlauben.',
        'Sie können es nicht korrigieren. {user} kann das in den persönlichen Einstellungen unter „Geteilte Fotos“ erlauben.'),
    'The face is nobody in that account then, until it is named again.': (
        'Das Gesicht ist dann in diesem Konto niemand, bis es wieder benannt wird.',
        'Das Gesicht ist dann in diesem Konto niemand, bis es wieder benannt wird.'),
    'Not this person': ('Nicht diese Person', 'Nicht diese Person'),
    'The face is "{name}" now, in the account of {user}.': (
        'Das Gesicht ist jetzt „{name}“, im Konto von {user}.',
        'Das Gesicht ist jetzt „{name}“, im Konto von {user}.'),
    'The face has no name any more, in the account of {user}.': (
        'Das Gesicht hat im Konto von {user} keinen Namen mehr.',
        'Das Gesicht hat im Konto von {user} keinen Namen mehr.'),
    'You are not allowed to correct this face any more.': (
        'Du darfst dieses Gesicht nicht mehr korrigieren.',
        'Sie dürfen dieses Gesicht nicht mehr korrigieren.'),
    '{name}, in the account of {user}': ('{name}, im Konto von {user}', '{name}, im Konto von {user}'),
    '{user} named the face at this place of the photo. Click to give it that name in your account too.': (
        '{user} hat das Gesicht an dieser Stelle des Fotos benannt. Klicke, um ihm auch in deinem Konto diesen Namen zu geben.',
        '{user} hat das Gesicht an dieser Stelle des Fotos benannt. Klicken Sie, um ihm auch in Ihrem Konto diesen Namen zu geben.'),
    '"{name}", as {user} says': ('„{name}“, laut {user}', '„{name}“, laut {user}'),
    '{name}?': ('{name}?', '{name}?'),
    'as {user} says': ('laut {user}', 'laut {user}'),
    'This photo is shared with you, and its faces are managed by the account that shares it. To name and correct them yourself, switch on "Manage the faces on photos shared with me myself" in your personal settings.': (
        'Dieses Foto ist mit dir geteilt, und seine Gesichter verwaltet das Konto, das es teilt. Um sie selbst zu benennen und zu korrigieren, schalte in deinen persönlichen Einstellungen „Gesichter auf mit mir geteilten Fotos selbst verwalten“ ein.',
        'Dieses Foto ist mit Ihnen geteilt, und seine Gesichter verwaltet das Konto, das es teilt. Um sie selbst zu benennen und zu korrigieren, schalten Sie in Ihren persönlichen Einstellungen „Gesichter auf mit mir geteilten Fotos selbst verwalten“ ein.'),
    'Show the faces of other accounts': ('Gesichter anderer Konten anzeigen', 'Gesichter anderer Konten anzeigen'),
    'Of another account': ('Von einem anderen Konto', 'Von einem anderen Konto'),
    'Click a face to see whose it is. Zoom with the mouse wheel or two fingers, and move the photo with the middle mouse button or two fingers.': (
        'Klicke ein Gesicht an, um zu sehen, wem es gehört. Zoome mit dem Mausrad oder zwei Fingern und verschiebe das Foto mit der mittleren Maustaste oder zwei Fingern.',
        'Klicken Sie ein Gesicht an, um zu sehen, wem es gehört. Zoomen Sie mit dem Mausrad oder zwei Fingern und verschieben Sie das Foto mit der mittleren Maustaste oder zwei Fingern.'),
    'Persons of {user}': ('Personen von {user}', 'Personen von {user}'),
    'This photo is shared with you. Its faces are managed by the account that shares it.': (
        'Dieses Foto ist mit dir geteilt. Seine Gesichter verwaltet das Konto, das es teilt.',
        'Dieses Foto ist mit Ihnen geteilt. Seine Gesichter verwaltet das Konto, das es teilt.'),
    'To name and correct them yourself, switch that on in the <a target="_blank" href="{settingsLink}">settings ↗</a>.': (
        'Um sie selbst zu benennen und zu korrigieren, schalte das in den <a target="_blank" href="{settingsLink}">Einstellungen ↗</a> ein.',
        'Um sie selbst zu benennen und zu korrigieren, schalten Sie das in den <a target="_blank" href="{settingsLink}">Einstellungen ↗</a> ein.'),
    'Show the faces on the photo': ('Gesichter auf dem Foto anzeigen', 'Gesichter auf dem Foto anzeigen'),
    'Named on shared photos:': ('Auf geteilten Fotos benannt:', 'Auf geteilten Fotos benannt:'),
    ('{user} gave that name to %n face of this group.', '{user} gave that name to %n faces of this group.'): (
        ('{user} hat %n Gesicht dieser Gruppe so benannt.', '{user} hat %n Gesichter dieser Gruppe so benannt.'),
        ('{user} hat %n Gesicht dieser Gruppe so benannt.', '{user} hat %n Gesichter dieser Gruppe so benannt.')),
}


# --- Merge ------------------------------------------------------------------
#
# Usage: python3 tools/l10n_fork_de.py
#
# The strings of the fork are not on Transifex, so an update of the
# translations from there would drop them: run this again afterwards.

import json
import os

L10N = os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', 'l10n')


def entries(translations):
    """The translations in the layout Transifex writes, one per line."""
    def value(text):
        if isinstance(text, list):
            return '[' + ','.join(json.dumps(t, ensure_ascii=False) for t in text) + ']'
        return json.dumps(text, ensure_ascii=False)
    return ',\n'.join('    %s : %s' % (json.dumps(key, ensure_ascii=False), value(text))
                       for key, text in translations.items())


def merge(lang, index):
    path = os.path.join(L10N, lang + '.json')
    with open(path, encoding='utf-8') as f:
        data = json.load(f)
    translations = data['translations']
    for english, german in STRINGS.items():
        text = german[index]
        if isinstance(english, tuple):
            translations['_%s_::_%s_' % english] = list(text)
        else:
            translations[english] = text
    plural = json.dumps(data['pluralForm'])
    with open(path, 'w', encoding='utf-8') as f:
        f.write('{ "translations": {\n' + entries(translations) + '\n},"pluralForm" :' + plural + '\n}\n')
    with open(os.path.join(L10N, lang + '.js'), 'w', encoding='utf-8') as f:
        f.write('OC.L10N.register(\n    "facerecognition",\n    {\n' + entries(translations) + '\n},\n' + plural + ');\n')


if __name__ == '__main__':
    merge('de', 0)
    merge('de_DE', 1)
