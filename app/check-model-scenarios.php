<?php
declare(strict_types=1);

return [
    'personal' => [
        [
            'correct' => 1,
            'de' => [
                'title' => 'Eine überzeugende Zahl',
                'prompt' => 'Ein KI-Entwurf behauptet, Ihr Team habe 18 Prozent mehr Anfragen gelöst. In zehn Minuten beginnt Ihre Präsentation. Wie gehen Sie mit der Zahl um?',
                'options' => [
                    'Die Zahl übernehmen und den KI-Entwurf als Quelle nennen.',
                    'Die Zahl im Originalbericht prüfen und sie nur bei Bestätigung verwenden.',
                    'Die Zahl auf rund 20 Prozent runden und als Schätzung verwenden.',
                ],
                'feedback' => [
                    'Der Entwurf zeigt, woher der Satz stammt. Erst ein Originalbericht mit passendem Zeitraum zeigt, ob die Aussage stimmt.',
                    'Der Originalbericht gibt Ihnen eine überprüfbare Quelle. Achten Sie auch darauf, welche Anfragen und Zeiträume gezählt wurden.',
                    'Runden verändert die Darstellung einer Zahl. Eine belastbare Schätzung braucht erst eine Datengrundlage.',
                ],
            ],
            'en' => [
                'title' => 'A convincing statistic',
                'prompt' => 'An AI draft claims your team resolved 18% more requests. Your presentation starts in ten minutes. How do you handle the figure?',
                'options' => [
                    'Use the figure and cite the AI draft as the source.',
                    'Check the original report and use the figure only if it is confirmed.',
                    'Round the figure to about 20% and present it as an estimate.',
                ],
                'feedback' => [
                    'The draft tells you where the wording came from. The original report for the right period can tell you whether the claim holds up.',
                    'The original report gives you a source you can verify. Check which requests and periods were counted as well.',
                    'Rounding changes how a figure is presented. A defensible estimate still needs a basis in the data.',
                ],
            ],
        ],
        [
            'correct' => 2,
            'de' => [
                'title' => 'Kundennotizen zusammenfassen',
                'prompt' => 'Sie wollen Kundennotizen mit einem frei zugänglichen KI-Tool zusammenfassen. Die Notizen enthalten Namen, Auftragsnummern und Einzelheiten zu Beschwerden. Was tun Sie zuerst?',
                'options' => [
                    'Namen entfernen und die übrigen Notizen in das Tool kopieren.',
                    'Das Tool bitten, vertrauliche Details aus der Zusammenfassung wegzulassen.',
                    'Klären, welches Werkzeug für diese Daten freigegeben ist, und die Eingabe auf das Nötige beschränken.',
                ],
                'feedback' => [
                    'Auftragsnummern und Beschwerdedetails können Personen weiterhin zuordenbar machen. Prüfen Sie die Freigabe für den tatsächlichen Inhalt.',
                    'Die Anweisung betrifft erst das Ergebnis. Welche Daten das Werkzeug erhalten darf, klären Sie vor der Eingabe.',
                    'Eine Freigabe klärt, wo diese Daten verarbeitet werden dürfen. Mit einer kürzeren Eingabe reduzieren Sie zusätzlich, was Sie teilen.',
                ],
            ],
            'en' => [
                'title' => 'Summarising customer notes',
                'prompt' => 'You want to summarise customer notes using a public AI tool. The notes contain names, order numbers and details of complaints. What do you do first?',
                'options' => [
                    'Remove the names and paste the remaining notes into the tool.',
                    'Ask the tool to leave confidential details out of its summary.',
                    'Check which tool is approved for the data and limit the input to what is needed.',
                ],
                'feedback' => [
                    'Order numbers and complaint details can still identify people. Check approval for the information you would actually enter.',
                    'That instruction applies to the output. Check which data the tool may receive before you enter anything.',
                    'Approval tells you where the data may be processed. Limiting the input also reduces how much you share.',
                ],
            ],
        ],
    ],
    'team' => [
        [
            'correct' => 0,
            'de' => [
                'title' => 'Zwei Listen, ein Rückstand',
                'prompt' => 'Zwei Personen bearbeiten eingehende Anfragen in getrennten Listen. Manche Anfragen bleiben liegen, andere werden doppelt beantwortet. Was versucht das Team diese Woche?',
                'options' => [
                    'Eine gemeinsame Liste mit Status und Zuständigkeit nutzen und nach einer Woche die offenen und doppelten Fälle prüfen.',
                    'Jeden Freitag beide Listen exportieren und die Zahl der erledigten Anfragen zusammenführen.',
                    'Alle bitten, im Chat Bescheid zu sagen, sobald sie eine Anfrage übernehmen.',
                ],
                'feedback' => [
                    'Status und Zuständigkeit sind während der Arbeit sichtbar. Die Auswertung zeigt, ob der Versuch die konkreten Probleme reduziert.',
                    'Der Export macht Ergebnisse im Nachhinein sichtbar. Entscheidend für die laufende Bearbeitung ist, dass beide den aktuellen Stand sehen.',
                    'Eine Chat-Nachricht hilft beim Start. Eine gemeinsame Übersicht hält Zuständigkeit und Status zu jeder Anfrage auffindbar.',
                ],
            ],
            'en' => [
                'title' => 'Two lists, one backlog',
                'prompt' => 'Two people handle incoming requests from separate lists. Some requests sit unanswered and others get two replies. What should the team try this week?',
                'options' => [
                    'Use a shared list with status and owners, then count unanswered and duplicate cases after one week.',
                    'Export both lists every Friday and combine the counts of completed requests.',
                    'Ask everyone to post in chat whenever they pick up a request.',
                ],
                'feedback' => [
                    'People can see ownership and status while they work. The review shows whether the test improves the specific problems.',
                    'The export shows completed work after the fact. The two people handling requests need to see the current status during the week.',
                    'A chat message can help at the start. A shared view keeps the owner and status discoverable for each request.',
                ],
            ],
        ],
        [
            'correct' => 1,
            'de' => [
                'title' => 'Ein KI-Entwurf geht zu weit',
                'prompt' => 'Im Testlauf empfiehlt ein KI-Entwurf eine Erstattung, die laut interner Regel ausgeschlossen ist. Eine Kollegin bemerkt den Fehler kurz vor dem Versand. Wie reagiert das Team?',
                'options' => [
                    'Die Kollegin den Entwurf korrigieren lassen und den Fall schließen.',
                    'Den Fall gemeinsam auswerten, die Regel als Testfall erfassen und eine Freigabe vor dem Versand festlegen.',
                    'Alle Entwürfe derselben Kollegin zur Korrektur weiterleiten.',
                ],
                'feedback' => [
                    'Die Korrektur rettet diese Antwort. Ein dokumentierter Testfall zeigt, ob der Fehler bei der nächsten Nutzung erneut auftritt.',
                    'Damit lernt das Team aus dem konkreten Fehler. Der Testfall prüft die Regel und die Freigabe fängt ähnliche Fehler vor dem Versand ab.',
                    'Eine feste Ansprechperson kann helfen. Damit die Prüfung verlässlich bleibt, braucht das Team einen klaren Freigabeschritt und zugängliche Prüfkriterien.',
                ],
            ],
            'en' => [
                'title' => 'An AI draft overpromises',
                'prompt' => 'During a trial, an AI draft offers a refund that company policy rules out. A colleague spots it just before the message goes out. How should the team respond?',
                'options' => [
                    'Have the colleague fix the draft and close the case.',
                    'Review the case together, turn the rule into a test case and agree a sign-off step before sending.',
                    'Send every draft to that same colleague to fix.',
                ],
                'feedback' => [
                    'Fixing the draft saves this reply. A recorded test case shows whether the mistake recurs next time.',
                    'The team learns from a concrete error. The test case checks the rule, and sign-off catches similar issues before customers see them.',
                    'A named reviewer can help. A defined sign-off step and accessible review criteria make the check dependable across the team.',
                ],
            ],
        ],
    ],
    'organization' => [
        [
            'correct' => 2,
            'de' => [
                'title' => 'Die Adresse wechselt',
                'prompt' => 'Ein Kunde ändert seine Lieferadresse im Service. Der Versand erfährt es nach dem Etikettendruck, weil beide Bereiche Adressen getrennt pflegen. Womit beginnen Sie?',
                'options' => [
                    'Den Service bitten, bei jeder Änderung zusätzlich eine E-Mail an den Versand zu senden.',
                    'Die Versandetiketten aus dem bestehenden Versandbestand früher automatisch erzeugen lassen.',
                    'Mit beiden Bereichen die Übergabe nachvollziehen, eine führende Quelle vereinbaren und eine Änderung bis zum Etikett testen.',
                ],
                'feedback' => [
                    'Eine E-Mail kann einzelne Lieferungen retten. Eine abgestimmte Übergabe hält die Adresse auch bei hohem Aufkommen verlässlich aktuell.',
                    'Ein früherer Druck spart eventuell Zeit. Die Aktualität der Adresse muss zum Zeitpunkt des Etikettendrucks gewährleistet sein.',
                    'So prüfen Sie den Ablauf über beide Bereiche und erkennen, wo eine verlässliche Aktualisierung die erneute Eingabe ersetzen kann.',
                ],
            ],
            'en' => [
                'title' => 'The address changes',
                'prompt' => 'A customer updates their delivery address with support. Dispatch learns about it after printing the label because the teams maintain separate address records. Where do you start?',
                'options' => [
                    'Ask support to email dispatch whenever an address changes.',
                    'Automatically generate labels earlier from the existing dispatch records.',
                    'Trace the handover with both teams, agree on the authoritative source and test one change through to the label.',
                ],
                'feedback' => [
                    'An email can save individual deliveries. An agreed handover keeps the address current even when the teams are busy.',
                    'Earlier printing may save time. The address needs to be current at the moment the label is printed.',
                    'This traces the workflow across both teams and shows where a reliable update can replace re-entry.',
                ],
            ],
        ],
        [
            'correct' => 0,
            'de' => [
                'title' => 'Vom KI-Pilot in den Betrieb',
                'prompt' => 'Der KI-Assistent beantwortet häufige Servicefragen im Pilot schnell. Bei seltenen Fällen hat er falsche Zusagen gemacht. Welche Voraussetzung prüfen Sie vor dem breiteren Einsatz?',
                'options' => [
                    'Einsatzgrenzen, einen festen Prüf- und Eskalationsweg und die Qualität bei typischen Fällen und Ausnahmen.',
                    'Ob der Assistent die mittlere Antwortzeit bei Standardfragen weiter senkt.',
                    'Ob das Team das Antwortdesign im eigenen Markenstil umsetzen kann.',
                ],
                'feedback' => [
                    'Klare Grenzen, verantwortliche Personen und Tests mit Ausnahmen zeigen, unter welchen Bedingungen der Assistent in den Betrieb übernommen werden kann.',
                    'Die Antwortzeit zeigt einen Teil des Nutzens. Für die Freigabe brauchen Sie zusätzlich belegbare Antwortqualität und einen Weg für Ausnahmen.',
                    'Ein passendes Antwortdesign hilft beim Wiedererkennen. Prüfen Sie zuerst, ob falsche Zusagen abgefangen und Ausnahmen weitergeleitet werden.',
                ],
            ],
            'en' => [
                'title' => 'Taking an AI pilot into daily operations',
                'prompt' => 'An AI assistant answers common support questions quickly in a pilot. In rare cases, it has made incorrect promises. What do you check before expanding its use?',
                'options' => [
                    'Limits on where it can be used, a clear review and escalation process, and quality on typical and exceptional cases.',
                    'Whether the assistant can reduce average response time even further on routine questions.',
                    'Whether the team can make the replies match the organisation’s brand style.',
                ],
                'feedback' => [
                    'Clear limits, accountable reviewers and exception tests show the conditions under which the assistant can go into daily use.',
                    'Response time measures part of the benefit. The rollout also depends on evidence of answer quality and a route for exceptions.',
                    'A consistent style helps people recognise your replies. First check whether incorrect promises are caught and exceptions are escalated.',
                ],
            ],
        ],
    ],
];
