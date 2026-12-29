<?php

declare(strict_types=1);

// ===========================================================================
// Einrichtungsassistent fuer WPHub lokal (Wolf ISM8), nur ab Symcon 9.1 (SUITE.md "Einrichtungsassistent"):
// PopupAlert mit vier Seiten in fester Folge. Er speichert nichts: am Ende setzt er nur die zwei Freigabe-Haekchen
// im offenen Formular (UpdateFormField), gespeichert wird erst mit "Aenderungen uebernehmen".
// Seitenskripte nutzen nur Felder der eigenen Seite; "Weiter" ist nie gesperrt, weil das ISM8 nach seinem
// Neustart bis zu 2 Minuten brauchen kann.
// ===========================================================================

trait WPISM8_Assistant
{
    /** Seiten im Popup gibt es erst ab Symcon 9.1; die Mindestversion des Moduls bleibt 9.0. */
    private function wizardAvailable(): bool
    {
        return function_exists('IPS_GetKernelVersion') && version_compare((string)IPS_GetKernelVersion(), '9.1', '>=');
    }

    /** Knopf im Abschnitt "Verbindung". */
    private function wizardButtons(): array
    {
        if (!$this->wizardAvailable()) {
            return [];
        }
        return [['type' => 'Button', 'caption' => WPISM8_Text::t('🧭 Setup assistant'), 'onClick' => 'WPISM8_WizardOpen($id);']];
    }

    /** Popup mit allen Seiten. Bei einer noch nie verbundenen Instanz oeffnet es sich einmal von selbst. */
    private function wizardElements(): array
    {
        if (!$this->wizardAvailable()) {
            return [];
        }
        $auto = $this->ReadAttributeInteger('LastSeenAt') === 0 && $this->ReadAttributeInteger('WizardShown') === 0;
        if ($auto) {
            $this->WriteAttributeInteger('WizardShown', 1);
        }
        $titles = [
            'prepare'    => WPISM8_Text::t('Step 1 of 4 · Preparation'),
            'connection' => WPISM8_Text::t('Step 2 of 4 · Connection'),
            'devices'    => WPISM8_Text::t('Step 3 of 4 · Devices'),
            'release'    => WPISM8_Text::t('Step 4 of 4 · Permissions'),
        ];
        $pages = [];
        foreach ($titles as $page => $caption) {
            // Inhalt wird beim Anzeigen gebaut, damit Adresse, Verbindung und Geraete aktuell sind.
            $pages[] = ['name' => $page, 'caption' => $caption, 'items' => 'return WPISM8_WizardItems($id, "' . $page . '");'];
        }
        $pages[3]['onConfirm'] = 'echo WPISM8_WizardApply($id, (bool) $WizWrite, (bool) $WizEms);';
        $pages[3]['nextPage'] = -1;
        return [[
            'type' => 'PopupAlert', 'name' => 'Wizard', 'visible' => $auto,
            'popup' => ['caption' => WPISM8_Text::t('Setup assistant'), 'width' => '700px', 'closeCaption' => WPISM8_Text::t('Cancel'),
                'initialPage' => 'prepare', 'pages' => $pages],
        ]];
    }

    /** WPISM8_WizardOpen($id) -- Knopf "Einrichtungsassistent". */
    public function WizardOpen(): void
    {
        $this->UpdateFormField('Wizard', 'popup.initialPage', 'prepare');
        $this->UpdateFormField('Wizard', 'visible', true);
    }

    /** WPISM8_WizardItems($id, $Page) -- Inhalt einer Seite, gebaut beim Anzeigen. */
    public function WizardItems(string $Page): array
    {
        $label = fn (string $caption): array => ['type' => 'Label', 'caption' => $caption];
        $again = ['type' => 'Button', 'caption' => WPISM8_Text::t('🔄 Check again'), 'onClick' => 'WPISM8_WizardRefresh($id, "' . $Page . '");'];
        switch ($Page) {
            case 'prepare':
                $items = [
                    $label(WPISM8_Text::t('This assistant connects the Wolf ISM8 in four steps. Nothing is saved until you click "Apply changes" in the form.')),
                    $label(WPISM8_Text::t('Required: a Wolf BM-2 control unit.')),
                    $label(WPISM8_Text::t('1. Open the web page of the ISM8 → Network.')),
                    $label(WPISM8_Text::t('2. Target server IP: %s', implode(' / ', $this->symconAddresses()))),
                    $label(WPISM8_Text::t('3. Target server port: %d', (int)$this->ReadPropertyInteger('Port'))),
                    $label(WPISM8_Text::t('4. Save, then disconnect the ISM8 from power and switch it on again.')),
                    $label(WPISM8_Text::t('This is the saved port. For another one: cancel, change it in the panel "Connection", apply and start the assistant again.')),
                    $label(WPISM8_Text::t('Not yet tested on a real ISM8. Please report errors with the debug output in the forum.')),
                ];
                if ((int)(IPS_GetInstance($this->InstanceID)['ConnectionID'] ?? 0) === 0) {
                    $items[] = $label(WPISM8_Text::t('❌ No Server Socket connected.'));
                }
                return $items;
            case 'connection':
                return [
                    ['type' => 'Label', 'name' => 'WizConnection', 'caption' => $this->connectionInfo()],
                    $again,
                    $label(WPISM8_Text::t('After the restart of the ISM8 it can take up to 2 minutes. You can also continue without a connection.')),
                ];
            case 'devices':
                return [
                    ['type' => 'Label', 'name' => 'WizDevices', 'caption' => $this->deviceInfo()],
                    $again,
                    $label(WPISM8_Text::t('Variables are only created for devices that are present.')),
                    $label(WPISM8_Text::t('Devices added to the eBus later are only detected after a restart of the ISM8.')),
                ];
            case 'release':
                // Mit den gespeicherten Werten vorbelegt, damit ein zweiter Durchlauf nichts still umstellt.
                $items = [
                    $label(WPISM8_Text::t('Both are switched off from the factory. You can change them at any time.')),
                    ['type' => 'CheckBox', 'name' => 'WizWrite', 'caption' => WPISM8_Text::t('Allow writing to the ISM8'),
                        'value' => $this->ReadPropertyBoolean('WriteEnabled')],
                    $label(WPISM8_Text::t('Hot water setpoint, program selection, setpoint correction and ventilation. The BM-2 stores them permanently, so the module only sends changes, with a minimum interval.')),
                    ['type' => 'CheckBox', 'name' => 'WizEms', 'caption' => WPISM8_Text::t('Energy management may charge hot water'),
                        'value' => $this->ReadPropertyBoolean('EmsControl')],
                    $label(WPISM8_Text::t('Only release this if the hot water is heated by the heat pump. With a gas or oil boiler in the system the charge may be done by the boiler.')),
                ];
                if ($this->gasHeatGeneratorPresent()) {
                    $items[] = $label(WPISM8_Text::t('⚠️ A gas or oil boiler was detected on this ISM8. Check which device heats the hot water before releasing.'));
                }
                $items[] = $label(WPISM8_Text::t('"OK" sets the two checkboxes in the form. Then click "Apply changes".'));
                return $items;
        }
        return [];
    }

    /** WPISM8_WizardRefresh($id, $Page) -- Knopf "Erneut pruefen". */
    public function WizardRefresh(string $Page): void
    {
        if ($Page === 'connection') {
            $this->UpdateFormField('WizConnection', 'caption', $this->connectionInfo());
        } elseif ($Page === 'devices') {
            $this->UpdateFormField('WizDevices', 'caption', $this->deviceInfo());
        }
    }

    /** WPISM8_WizardApply($id, $Write, $Ems) -- letzte Seite: nur die zwei Haekchen im Formular setzen. */
    public function WizardApply(bool $Write, bool $Ems): string
    {
        $this->UpdateFormField('WriteEnabled', 'value', $Write);
        $this->UpdateFormField('EmsControl', 'value', $Ems);
        if ($Write === $this->ReadPropertyBoolean('WriteEnabled') && $Ems === $this->ReadPropertyBoolean('EmsControl')) {
            return WPISM8_Text::t('✅ Done. The permissions stay as they were.');
        }
        return WPISM8_Text::t('✅ The permissions are set in the form. Now click "Apply changes", only then are they saved.');
    }
}
