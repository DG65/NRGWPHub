🇩🇪 [Deutsche Fassung](README.md)

# WPHub — heat pump cloud connection for Symcon

![Symcon](https://img.shields.io/badge/Symcon-PHPModul-blue)
![Module Version](https://img.shields.io/badge/Module_Version-0.19.3-blue)
![Symcon Version](https://img.shields.io/badge/Symcon_Version-9.0%2B-blue)
![License](https://img.shields.io/badge/License-PolyForm_Noncommercial_1.0.0-lightgrey)
[![Check Style](https://github.com/DG65/NRGWPHub/actions/workflows/check-style.yml/badge.svg)](https://github.com/DG65/NRGWPHub/actions/workflows/check-style.yml)
[![PayPal](https://img.shields.io/badge/PayPal-Me-blue?logo=paypal)](https://paypal.me/DietmarGureth)

## Overview

WPHub connects Symcon to heat pump manufacturer clouds and makes the devices it finds available to the NRG-Stack family (e.g. EMS) through the `WPHUB_GetFunctions()` contract (`Type=>'heatpump'`) — consistent with [HeishaMon](https://github.com/DG65/NRGHeishaMon), which provides the same contract for the local/MQTT connection of Panasonic heat pumps with the HeishaMon board.

**Supported manufacturers:** a "Manufacturer" property selects per instance between **Panasonic Comfort Cloud** (Aquarea) and **Vaillant myVAILLANT** (aroTHERM/aroTHERM plus) — a cloud alternative to HeishaMon for users without the HeishaMon board. Further manufacturer clouds (Mitsubishi MELCloud, Viessmann, ...) will follow through the community as soon as users with matching hardware are found for testing — unlike Modbus meters (MeterHub), practically every manufacturer cloud has its own, mostly undocumented authentication/API scheme, hence "one manufacturer at a time" instead of one common driver. Local connections without a cloud: [WPModbusHub](https://github.com/DG65/NRGWPModbusHub) (Modbus), [HeishaMon](https://github.com/DG65/NRGHeishaMon) (MQTT).

## Requirement

**Symcon 9.0 or newer.** With older versions (e.g. 8.1) the Module Store does not show the module and the search reports “No modules found”. Update to Symcon 9.0 first, then search the store for the exact name “NRG-Stack WPHub”.

## Status

Panasonic has been running on a real account for several builds (Aquarea, standard adapter STD_ADP-TAW1). Vaillant is confirmed on two real systems by testers (tli controller and vrc700 controller).

- **Login** to the Panasonic Comfort Cloud (Auth0/PKCE handshake like the official app; same account as in the app). You enter the password in the login window (button "Log in …"). It is only used for the one-time login and is not stored — only the access key is kept (note: Symcon does not encrypt attributes at rest). Accounts with two-factor authentication are not supported yet.
- **Device search:** the Aquarea heat pumps of the account are found automatically; WPHub deliberately does not include air conditioners.
- **Rich variables per heat pump:** reachability, operation (raw + normalized family enum), outdoor temperature, hot water (actual/setpoint), heating zones (actual/setpoint), quiet mode, powerful mode, eco/comfort mode, defrost mode, holiday timer, emergency modes, error count/text and daily energy (heating/cooling/hot water/total, informational only).
- **Control authority per device** (`managedBy`): deliberately coexists with [HeishaMon](https://github.com/DG65/NRGHeishaMon) on the same system — per heat pump you choose who actually regulates.
- **Heating circuit 1 from your own controller:** flow temperature, pump and mixing valve position can be linked to existing Symcon variables (panel "External sensors & meters", every manufacturer, applies to the whole instance). A linked flow temperature takes precedence over the value from the cloud.
- **EMS contract:** `WPHUB_GetFunctions()` returns a `Type=>'heatpump'` entry per device (contractVersion 1.15). `PowerID`/`EnergyID` stay 0 unless linked manually to an external meter variable (e.g. from MeterHub) — the Comfort Cloud itself provides neither instantaneous power nor cumulative counters, and by the family rule energy is never extrapolated from daily values.
- **Vaillant myVAILLANT:** its own form panel "☁️ Vaillant myVAILLANT", its own login (Keycloak/OIDC + PKCE + ALTCHA proof of work). Provides reachability, outdoor temperature, flow/buffer temperature, hot water (actual/setpoint), heating circuits 1 and 2, room temperature/humidity, system pressure, operating states and daily energy (electricity, heat generated, environmental energy) from the manufacturer's energy interface (queried only every four hours, the manufacturer's quota is limited). **Read-only by design** (no control commands). Built after the actively maintained reference [signalkraft/myPyllant](https://github.com/signalkraft/myPyllant).

- **Kronoterm Cloud:** read only, via Kronoterm's undocumented cloud interface, tested on one system so far. Electrical power and energy only via external meter variables (the WPModbusHub provides them locally via Modbus). Selectable additional values. The credentials stay stored as an attribute because the cloud has no token. Based on a contribution by Dirk Allard, details: [KRONOTERM.md](KRONOTERM.md).

Open: 2FA support (Panasonic), control for Vaillant. See [CLAUDE.md](CLAUDE.md) for the full handover context (German).

## WPHub local (Wolf ISM8)

Second module of this library (prefix `WPISM8`): connects the Wolf **ISM8i/ISM8e** interface locally, without a cloud. The only basis is the Wolf manual "ISM8i – eBus/Ethernet interface, from FW 1.90" (3064356, 10/2024).

- **Requirement:** a Wolf BM-2 control unit and an ISM8i/ISM8e. Devices e.g.: heat pumps BWL-1S, CHA, FHA; gas/oil appliances CGB-2, MGK-2, TOB, COB-2, TGB-2; mixer, cascade and solar modules; CWL Excellent/CWL-2 ventilation. Not reachable through the ISM8 are e.g. CHC split, BWL-2 and BWS-1.
- **Set-up:** the ISM8 connects to Symcon by itself. The instance creates a Server Socket (port adjustable, default 12004, only a convention). The form shows the Symcon address and the port to enter as target server IP and target server port in the ISM8 web page; then restart the ISM8.
- **Assistant (from Symcon 9.1):** the button "Setup assistant" in the panel "Connection" leads through preparation, connection, detected devices and permissions in four steps. Nothing is saved until you click "Apply changes".
- **Device detection:** variables are only created for devices that are present (BM-2 detection, DP 251/355–361, device type per heat generator).
- **Writing** (hot water setpoint, program selection, setpoint correction, one-time hot water charge, CWL program, intensive ventilation, humidity protection, filter reset): off by default. The BM-2 stores these values in its permanent memory, so the module only sends on change and at most once per minimum interval (default 300 s).
- **NRG-Stack:** `WPISM8_GetFunctions()` returns one entry per heat pump (up to 4) in the `heatpump` contract 1.19. `PowerID` is the power consumption reported by the heat pump, `EnergyID` is calculated from it (`energyMeasured` false). The only lever for the EMS is the one-time hot water charge as an additional run (`optionalRunID`, `failsafeMode` 'maxDuration'), off by default and only after release in the instance. A CWL appears in the same list as an entry in the `ventilation` contract 1.1 (with filter warning, air flows in m³/h). Gas and oil boilers only provide variables.
- **Status:** not yet tested on a real ISM8. The test bench (`php .tools/test-ism8.php`) checks against the example telegrams of the manual.

## Languages

The module is bilingual (German/English): form, messages, notes and the names of newly created variables follow the Symcon language. The source texts are English, the German version lives in `.tools/locale-de.json` (`php .tools/locale-bauen.php` writes `WPHub/locale.json` from it). Variables that already exist are not renamed.

## Part of the NRG-Stack

Part of the **NRG-Stack** — DG65's energy module family (brand, license, form style, contract versioning and further binding conventions are documented internally).

## License

PolyForm Noncommercial 1.0.0 — see [LICENSE](LICENSE). Free for private use, commercial use requires a license.
