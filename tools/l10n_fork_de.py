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
