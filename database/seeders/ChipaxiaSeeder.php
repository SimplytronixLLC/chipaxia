<?php

namespace Database\Seeders;

use App\Models\Part;
use App\Models\PartEnrichment;
use App\Models\Replacement;
use App\Models\RequestQuote;
use App\Models\SourcingRequest;
use App\Models\StockOffer;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ChipaxiaSeeder extends Seeder
{
    public function run(): void
    {
        $sqlite = DB::getDriverName() === 'sqlite';

        if ($sqlite) {
            DB::statement('PRAGMA foreign_keys = OFF');
        }

        DB::transaction(function () {
            RequestQuote::truncate();
            SourcingRequest::truncate();
            Replacement::truncate();
            StockOffer::truncate();
            DB::table('saved_parts')->truncate();
            Part::truncate();

            $parts = $this->seedParts();
            $this->seedReplacements($parts);
            $this->seedOffers($parts);
            $this->seedRequests($parts);
            $this->seedEnrichments();
        });

        if ($sqlite) {
            DB::statement('PRAGMA foreign_keys = ON');
        }
    }

    /**
     * @return array<string, Part>
     */
    private function seedParts(): array
    {
        $rows = [
            ['LM2576T-5.0', 'Texas Instruments', 'Power Management', '5V 3A step-down switching voltage regulator', 'TO-220-5', 'eol', '2023-06-30', true, 18, 2.1500, true, 'Original LM2576 family placed on EOL; high demand from legacy industrial power supplies.'],
            ['LM2576HVT-5.0', 'Texas Instruments', 'Power Management', '5V 3A high-voltage step-down regulator', 'TO-220-5', 'active', null, true, 8, 2.4800, false, 'Extended input voltage range (up to 60V) in the same TO-220-5 footprint.'],
            ['TPS5430DDA', 'Texas Instruments', 'Power Management', '3A 500kHz step-down converter with PowerPAD', 'SOIC-8', 'active', null, true, 6, 1.9200, true, 'Modern high-frequency alternative for legacy 3A buck designs.'],
            ['MC9S12XEP100MAG', 'NXP Semiconductors', 'Microcontrollers', '16-bit HCS12X MCU, 1MB Flash, 144-LQFP', 'LQFP-144', 'eol', '2024-03-31', true, 26, 18.7500, true, 'Long-lead EOL MCU common in automotive body and industrial motor-control boards.'],
            ['MC9S12XEP100CAG', 'NXP Semiconductors', 'Microcontrollers', '16-bit HCS12X MCU, 1MB Flash, lead-free 144-LQFP', 'LQFP-144', 'nrnd', null, true, 20, 21.4000, false, 'Lead-free package continuation of the XEP100 family; verify mask revision.'],
            ['SPC5121YV500', 'NXP Semiconductors', 'Microcontrollers', 'PowerPC e300 communications processor, 516-BGA', 'PBGA-516', 'obsolete', '2021-12-31', false, null, 64.0000, false, 'Fully obsolete networking processor; scarce original lots with traceable date codes.'],
            ['PIC18F4520-I/P', 'Microchip Technology', 'Microcontrollers', '8-bit MCU, 32KB Flash, 40-DIP', 'DIP-40', 'active', null, true, 6, 4.1200, false, 'Maintained through-hole MCU used in legacy test and control equipment.'],
            ['ATmega128A-AU', 'Microchip Technology', 'Microcontrollers', '8-bit AVR MCU, 128KB Flash, 64-TQFP', 'TQFP-64', 'nrnd', null, true, 14, 7.6500, true, 'NRND notice issued; last-time-buy windows closing across distributors.'],
            ['ATmega2560-16AU', 'Microchip Technology', 'Microcontrollers', '8-bit AVR MCU, 256KB Flash, 100-TQFP', 'TQFP-100', 'active', null, true, 10, 9.2000, false, 'Higher-density AVR migration target for ATmega128 designs.'],
            ['TMS320F2812PGFA', 'Texas Instruments', 'Microcontrollers', '32-bit fixed-point DSP controller, 150MHz, 176-LQFP', 'LQFP-176', 'obsolete', '2022-09-30', false, 30, 38.5000, true, 'Obsolete C2000 DSP still deployed in servo drives and power inverters.'],
            ['TMS320F28335PGFA', 'Texas Instruments', 'Microcontrollers', '32-bit floating-point Delfino DSP, 176-LQFP', 'LQFP-176', 'active', null, true, 12, 22.9000, false, 'Pin-compatible successor with floating-point unit; firmware port required.'],
            ['AD7190BRUZ', 'Analog Devices', 'Analog & Mixed-Signal', '24-bit sigma-delta ADC, 4-channel, TSSOP-24', 'TSSOP-24', 'active', null, true, 8, 8.4500, false, 'Precision ADC for weigh-scale and process-control inputs.'],
            ['ADS7843E', 'Texas Instruments', 'Analog & Mixed-Signal', '12-bit 4-wire touch screen controller, SSOP-16', 'SSOP-16', 'obsolete', '2020-05-31', false, null, 6.8000, false, 'Legacy Burr-Brown touch controller; original dated stock is scarce.'],
            ['TSC2046IPWR', 'Texas Instruments', 'Analog & Mixed-Signal', '12-bit 4-wire touch screen controller, TSSOP-16', 'TSSOP-16', 'active', null, true, 6, 2.3500, false, 'Verified form-fit-function replacement for ADS7843E.'],
            ['MAX3232CPE', 'Analog Devices', 'Interface', '3.0V to 5.5V dual RS-232 transceiver, DIP-16', 'DIP-16', 'eol', '2023-12-31', true, 16, 1.4800, true, 'Through-hole RS-232 staple affected by Maxim integrated EOL program.'],
            ['MAX3232ESE+', 'Analog Devices', 'Interface', '3V to 5.5V dual RS-232 transceiver, SOIC-16', 'SOIC-16', 'active', null, true, 6, 1.1200, false, 'Surface-mount equivalent of the MAX3232CPE.'],
            ['SP3232EEP', 'MaxLinear', 'Interface', '3.0V to 5.5V dual RS-232 transceiver, PDIP-16', 'PDIP-16', 'active', null, true, 8, 1.3500, false, 'Pin-for-pin DIP-16 drop-in with ±15kV ESD protection.'],
            ['XC95144XL-10TQG100C', 'AMD (Xilinx)', 'Logic & CPLD', '144-macrocell CPLD, 3.3V, 100-TQFP', 'TQFP-100', 'obsolete', '2022-06-30', true, 24, 24.7500, true, 'Obsolete Xilinx XC9500XL CPLD used in telecom and avionics glue logic.'],
            ['XC9572XL-10VQG64C', 'AMD (Xilinx)', 'Logic & CPLD', '72-macrocell CPLD, 3.3V, 64-VQFP', 'VQFP-64', 'active', null, true, 10, 12.9000, false, 'Smaller sibling in the XL family for re-engineered glue logic.'],
            ['S29GL128P90TFIR20', 'Infineon Technologies', 'Memory', '128Mb parallel Flash, 90ns, 3V, TSOP-56', 'TSOP-56', 'eol', '2024-01-31', true, 22, 11.6000, true, 'Parallel NOR Flash EOL; verified drop-in available in the S series.'],
            ['S29GL128S90TFI020', 'Infineon Technologies', 'Memory', '128Mb parallel Flash, 90ns, 3V, TSOP-56 (S-series)', 'TSOP-56', 'active', null, true, 10, 9.8000, false, 'Enhanced sector architecture with identical TSOP-56 pinout.'],
            ['M24M01-RMN6TP', 'STMicroelectronics', 'Memory', '1Mbit I2C serial EEPROM, SOIC-8', 'SOIC-8', 'active', null, true, 5, 1.7400, false, 'Industrial-temperature serial EEPROM for configuration storage.'],
            ['K9F1208U0B', 'Samsung Electronics', 'Memory', '64Mb NAND Flash, 8-bit, TSOP-48', 'TSOP-48', 'obsolete', '2019-11-30', false, null, 14.2000, false, 'End-of-life NAND; remaining stock predominantly older date codes requiring screening.'],
            ['IRF540NPBF', 'Infineon Technologies', 'Discrete & Power', 'N-channel HEXFET MOSFET, 100V, 33A', 'TO-220-3', 'active', null, true, 7, 0.9800, false, 'Broadly used power switching MOSFET.'],
            ['IRF540ZPBF', 'Infineon Technologies', 'Discrete & Power', 'N-channel MOSFET, 100V, 36A, ultra-low Rds(on)', 'TO-220-3', 'active', null, true, 8, 1.1400, false, 'Lower on-resistance drop-in in the same TO-220-3 package.'],
            ['LT1086CT-3.3', 'Analog Devices', 'Power Management', '3.3V 1.5A low dropout linear regulator, TO-220', 'TO-220-3', 'eol', '2023-08-31', false, 20, 3.9500, false, 'Legacy Linear Technology LDO; RoHS-compliant variant available.'],
            ['LT1086CT-3.3#PBF', 'Analog Devices', 'Power Management', '3.3V 1.5A low dropout regulator, RoHS, TO-220', 'TO-220-3', 'active', null, true, 10, 4.3500, false, 'RoHS-compliant direct replacement for LT1086CT-3.3.'],
            ['CY7C68013A-128AXC', 'Infineon Technologies', 'Interface', 'EZ-USB FX2LP USB 2.0 peripheral controller, 128-TQFP', 'TQFP-128', 'nrnd', null, true, 18, 12.4000, true, 'NRND USB controller in legacy data-acquisition hardware; OEM excess frequently available.'],
            ['MAX691ACPE', 'Analog Devices', 'Power Management', 'Microprocessor supervisor with battery switchover, DIP-16', 'DIP-16', 'obsolete', '2021-03-31', false, null, 9.2500, false, 'Obsolete supervisor circuit for industrial controllers with battery-backed SRAM.'],
            ['MAX691AESA+', 'Analog Devices', 'Power Management', 'Microprocessor supervisor with battery switchover, SOIC-16', 'SOIC-16', 'active', null, true, 8, 6.2000, false, 'RoHS SOIC-16 functional successor to MAX691ACPE.'],
        ];

        $map = [];

        foreach ($rows as [$number, $manufacturer, $category, $description, $package, $status, $eol, $rohs, $leadTime, $price, $featured, $note]) {
            $map[$number] = Part::firstOrCreate(
                ['manufacturer' => $manufacturer, 'part_number' => $number],
                [
                    'category' => $category,
                    'description' => $description,
                    'package_type' => $package,
                    'lifecycle_status' => $status,
                    'eol_date' => $eol,
                    'rohs_compliant' => $rohs,
                    'lead_time_weeks' => $leadTime,
                    'typical_price' => $price,
                    'featured' => $featured,
                    'sourcing_note' => $note,
                ]
            );
        }

        return $map;
    }

    /** @param array<string, Part> $parts */
    private function seedReplacements(array $parts): void
    {
        $rows = [
            ['LM2576T-5.0', 'LM2576HVT-5.0', 'form_fit_function', 'verified', 'Pin-for-pin drop-in with 60V input headroom', 'Identical TO-220-5 pinout and feedback network. Higher maximum input voltage (60V vs 45V). Confirm thermal margin at full 3A load in enclosed assemblies.', 'Chipaxia Engineering'],
            ['LM2576T-5.0', 'TPS5430DDA', 'functional_equivalent', 'engineering_review', 'Modern 500kHz buck alternative requiring PCB update', 'Higher switching frequency allows smaller magnetics, but the SOIC-8 PowerPAD footprint and feedback compensation differ. Recommended for redesigns rather than direct swap.', 'Chipaxia Engineering'],
            ['MC9S12XEP100MAG', 'MC9S12XEP100CAG', 'form_fit_function', 'verified', 'Lead-free package continuation of the XEP100 family', 'Same 144-LQFP pinout and HCS12X core. Verify mask set, XGATE module revision, and firmware binary compatibility before release.', 'Chipaxia Engineering'],
            ['TMS320F2812PGFA', 'TMS320F28335PGFA', 'pin_compatible', 'engineering_review', 'Floating-point C2000 successor in matching 176-LQFP', 'Mechanically pin-compatible. Peripheral register map, ADC sequencing, and clock configuration differ; firmware port and bench validation required.', 'Chipaxia Engineering'],
            ['ADS7843E', 'TSC2046IPWR', 'form_fit_function', 'verified', 'Verified 4-wire touch controller drop-in', 'Same SPI control word structure and 4-wire touch interface. TSSOP-16 vs SSOP-16 footprint; 12-bit conversion and lower supply current confirmed.', 'Chipaxia Engineering'],
            ['MAX3232CPE', 'SP3232EEP', 'form_fit_function', 'verified', 'Pin-for-pin PDIP-16 RS-232 drop-in', 'Identical pinout and 0.1µF charge-pump capacitors. Enhanced ±15kV ESD rating; output swing verified against RS-232 VOH specification.', 'Chipaxia Engineering'],
            ['MAX3232CPE', 'MAX3232ESE+', 'pin_compatible', 'engineering_review', 'Same silicon behavior in SOIC-16', 'Electrical characteristics match; footprint migration from DIP-16 to SOIC-16 required.', 'Chipaxia Engineering'],
            ['XC95144XL-10TQG100C', 'XC9572XL-10VQG64C', 'functional_equivalent', 'engineering_review', 'Reduced macrocell XL CPLD for re-fit designs', '72 vs 144 macrocells in a 64-VQFP package. Requires logic re-synthesis, pin re-assignment, and new JEDEC programming file.', 'Chipaxia Engineering'],
            ['S29GL128P90TFIR20', 'S29GL128S90TFI020', 'form_fit_function', 'verified', 'Verified 128Mb TSOP-56 NOR Flash drop-in', 'Identical pinout, 90ns access time, and command set. S-series adds uniform 64KB sectors; confirm bootloader sector assumptions.', 'Chipaxia Engineering'],
            ['LT1086CT-3.3', 'LT1086CT-3.3#PBF', 'form_fit_function', 'verified', 'RoHS-compliant direct replacement', 'Identical silicon die, 3.3V fixed output, and TO-220-3 pinout with matte-tin lead finish.', 'Chipaxia Engineering'],
            ['MAX691ACPE', 'MAX691AESA+', 'pin_compatible', 'engineering_review', 'SOIC-16 successor with matching supervisor thresholds', 'Same reset threshold and battery switchover behavior; DIP-to-SOIC footprint adaptation required.', 'Chipaxia Engineering'],
            ['ATmega128A-AU', 'ATmega2560-16AU', 'pin_compatible', 'engineering_review', 'Higher-memory AVR migration path', '256KB Flash and 8KB SRAM. Moves from 64-TQFP to 100-TQFP; fuse bits and port mappings must be updated.', 'Chipaxia Engineering'],
            ['IRF540NPBF', 'IRF540ZPBF', 'form_fit_function', 'verified', 'Lower Rds(on) in identical TO-220-3', 'Same gate-drain-source pinout and 100V rating with 36A continuous current. Review gate charge for legacy gate-driver rise times.', 'Chipaxia Engineering'],
            ['SPC5121YV500', 'MC9S12XEP100MAG', 'functional_equivalent', 'candidate', 'Architecture migration candidate, not a drop-in', 'Different CPU core, bus architecture, and peripherals. Included as a feasibility starting point for boards facing a total obsolescence event.', 'Chipaxia Engineering'],
        ];

        foreach ($rows as [$original, $replacement, $compatibility, $confidence, $summary, $notes, $verifiedBy]) {
            Replacement::firstOrCreate(
                [
                    'original_part_id' => $parts[$original]->id,
                    'replacement_part_id' => $parts[$replacement]->id,
                ],
                [
                    'compatibility' => $compatibility,
                    'confidence' => $confidence,
                    'summary' => $summary,
                    'technical_notes' => ltrim($notes),
                    'verified_by' => $verifiedBy,
                    'verified_at' => $confidence === 'verified' ? now()->subDays(14) : null,
                ]
            );
        }
    }

    /** @param array<string, Part> $parts */
    private function seedOffers(array $parts): void
    {
        $rows = [
            // [part, lot, supplier_code, source_type, region, qty, moq, price, date_code, condition, lead_days, verification, certs]
            ['LM2576T-5.0', 'LOT-2403-A81', 'OEM-EX-1042', 'oem_excess', 'US · Midwest', 4200, 100, 2.85, '2403', 'factory_sealed', 3, 'authenticated', ['COC', 'RoHS', 'Date Code', 'X-Ray']],
            ['LM2576T-5.0', 'LOT-2211-C17', 'FS-EU-088', 'factory_surplus', 'EU · Germany', 1200, 50, 3.10, '2211', 'factory_sealed', 5, 'screened', ['COC', 'Date Code', 'Sample Test']],
            ['LM2576T-5.0', 'LOT-1926-B04', 'VB-NA-419', 'verified_broker', 'US · Northeast', 650, 25, 3.45, '1926', 'new_original', 2, 'screened', ['COC', 'X-Ray']],
            ['MC9S12XEP100MAG', 'LOT-2322-M47', 'OEM-EX-1178', 'oem_excess', 'EU · Netherlands', 860, 10, 24.90, '2322', 'factory_sealed', 4, 'authenticated', ['COC', 'RoHS', 'Date Code', 'X-Ray', 'Decap']],
            ['MC9S12XEP100MAG', 'LOT-2114-M02', 'ACH-EU-032', 'authorized_channel', 'EU · UK', 240, 10, 28.50, '2114', 'factory_sealed', 7, 'authenticated', ['COC', 'RoHS', 'Date Code']],
            ['MC9S12XEP100CAG', 'LOT-2408-M19', 'FS-APAC-221', 'factory_surplus', 'APAC · Malaysia', 1500, 25, 22.75, '2408', 'factory_sealed', 6, 'authenticated', ['COC', 'RoHS', 'X-Ray']],
            ['TMS320F2812PGFA', 'LOT-2018-D91', 'OEM-EX-1204', 'oem_excess', 'US · Texas', 310, 5, 42.00, '2018', 'factory_sealed', 5, 'authenticated', ['COC', 'Date Code', 'X-Ray', 'Decap']],
            ['TMS320F2812PGFA', 'LOT-1832-D14', 'VB-APAC-077', 'verified_broker', 'APAC · Singapore', 95, 5, 47.50, '1832', 'new_original', 3, 'screened', ['COC', 'X-Ray', 'Sample Test']],
            ['TMS320F28335PGFA', 'LOT-2405-D33', 'ACH-NA-210', 'authorized_channel', 'US · Arizona', 640, 10, 23.40, '2405', 'factory_sealed', 4, 'authenticated', ['COC', 'RoHS', 'Date Code']],
            ['ATmega128A-AU', 'LOT-2309-A12', 'FS-EU-144', 'factory_surplus', 'EU · Czechia', 3400, 50, 8.15, '2309', 'factory_sealed', 5, 'authenticated', ['COC', 'RoHS', 'Date Code', 'X-Ray']],
            ['ATmega128A-AU', 'LOT-2140-A08', 'VB-EU-295', 'verified_broker', 'EU · Italy', 780, 25, 8.90, '2140', 'new_original', 2, 'screened', ['COC', 'Date Code']],
            ['MAX3232CPE', 'LOT-2351-I60', 'OEM-EX-1311', 'oem_excess', 'US · California', 9800, 100, 1.69, '2351', 'factory_sealed', 3, 'authenticated', ['COC', 'RoHS', 'Date Code', 'X-Ray']],
            ['MAX3232CPE', 'LOT-2024-I03', 'FS-APAC-309', 'factory_surplus', 'APAC · Taiwan', 4600, 100, 1.82, '2024', 'factory_sealed', 6, 'authenticated', ['COC', 'Date Code']],
            ['SP3232EEP', 'LOT-2407-I22', 'ACH-NA-118', 'authorized_channel', 'US · Colorado', 12000, 100, 1.42, '2407', 'factory_sealed', 2, 'authenticated', ['COC', 'RoHS', 'Date Code']],
            ['XC95144XL-10TQG100C', 'LOT-2216-L74', 'OEM-EX-1408', 'oem_excess', 'EU · France', 480, 5, 27.60, '2216', 'factory_sealed', 4, 'authenticated', ['COC', 'RoHS', 'Date Code', 'X-Ray', 'Decap']],
            ['XC95144XL-10TQG100C', 'LOT-1938-L11', 'VB-NA-502', 'verified_broker', 'US · Illinois', 120, 5, 31.25, '1938', 'new_original', 2, 'screened', ['COC', 'X-Ray', 'Sample Test']],
            ['S29GL128P90TFIR20', 'LOT-2250-M88', 'FS-APAC-412', 'factory_surplus', 'APAC · Japan', 2100, 25, 12.40, '2250', 'factory_sealed', 5, 'authenticated', ['COC', 'RoHS', 'Date Code', 'X-Ray']],
            ['S29GL128S90TFI020', 'LOT-2410-M05', 'ACH-APAC-064', 'authorized_channel', 'APAC · Japan', 3600, 25, 10.15, '2410', 'factory_sealed', 4, 'authenticated', ['COC', 'RoHS', 'Date Code']],
            ['CY7C68013A-128AXC', 'LOT-2342-U19', 'OEM-EX-1522', 'oem_excess', 'US · Oregon', 1750, 25, 13.70, '2342', 'factory_sealed', 3, 'authenticated', ['COC', 'RoHS', 'Date Code', 'X-Ray']],
            ['CY7C68013A-128AXC', 'LOT-2133-U07', 'FS-EU-266', 'factory_surplus', 'EU · Ireland', 620, 10, 14.35, '2133', 'factory_sealed', 6, 'authenticated', ['COC', 'Date Code']],
            ['K9F1208U0B', 'LOT-1844-N31', 'VB-APAC-188', 'verified_broker', 'APAC · Hong Kong', 2900, 50, 15.80, '1844', 'new_original', 4, 'screened', ['COC', 'X-Ray', 'Decap', 'Sample Test']],
            ['ADS7843E', 'LOT-2009-T18', 'OEM-EX-1610', 'oem_excess', 'US · Massachusetts', 1150, 50, 7.45, '2009', 'factory_sealed', 3, 'authenticated', ['COC', 'Date Code', 'X-Ray']],
            ['TSC2046IPWR', 'LOT-2406-T42', 'ACH-NA-330', 'authorized_channel', 'US · Texas', 5200, 100, 2.48, '2406', 'factory_sealed', 2, 'authenticated', ['COC', 'RoHS', 'Date Code']],
            ['LT1086CT-3.3', 'LOT-2022-P06', 'FS-NA-077', 'factory_surplus', 'US · Minnesota', 840, 25, 4.25, '2022', 'factory_sealed', 4, 'authenticated', ['COC', 'Date Code', 'X-Ray']],
            ['MAX691ACPE', 'LOT-1940-S22', 'VB-EU-411', 'verified_broker', 'EU · Sweden', 310, 10, 10.90, '1940', 'new_original', 5, 'screened', ['COC', 'X-Ray', 'Sample Test']],
            ['MAX691AESA+', 'LOT-2402-S09', 'ACH-EU-129', 'authorized_channel', 'EU · Germany', 1900, 50, 6.55, '2402', 'factory_sealed', 3, 'authenticated', ['COC', 'RoHS', 'Date Code']],
            ['SPC5121YV500', 'LOT-1836-C90', 'OEM-EX-1790', 'oem_excess', 'US · California', 64, 1, 78.00, '1836', 'factory_sealed', 7, 'authenticated', ['COC', 'Date Code', 'X-Ray', 'Decap']],
            ['IRF540NPBF', 'LOT-2411-Q55', 'ACH-NA-087', 'authorized_channel', 'US · Arizona', 18000, 100, 1.02, '2411', 'factory_sealed', 2, 'authenticated', ['COC', 'RoHS', 'Date Code']],
        ];

        foreach ($rows as [$partNumber, $lotCode, $supplierCode, $sourceType, $region, $qty, $moq, $price, $dateCode, $condition, $leadDays, $verification, $certs]) {
            StockOffer::firstOrCreate(
                ['lot_code' => $lotCode],
                [
                    'part_id' => $parts[$partNumber]->id,
                    'supplier_code' => $supplierCode,
                    'source_type' => $sourceType,
                    'region' => $region,
                    'quantity' => $qty,
                    'moq' => $moq,
                    'unit_price' => $price,
                    'date_code' => $dateCode,
                    'condition' => $condition,
                    'lead_time_days' => $leadDays,
                    'verification_level' => $verification,
                    'certifications' => $certs,
                    'is_verified' => true,
                    'is_active' => true,
                ]
            );
        }
    }

    /** @param array<string, Part> $parts */
    private function seedRequests(array $parts): void
    {
        $user = User::where('email', 'test@example.com')->first();

        $rows = [
            [
                'CX-2026-0001', $user?->id, 'Elena Vasquez', 'elena.vasquez@apexindustrial.com', 'Apex Industrial Automation',
                'MC9S12XEP100MAG', 'NXP Semiconductors', 'MC9S12XEP100MAG', 1200, 22.0000, '2026-03-15', 'urgent', 'eol', 'open',
                'Replacement for boards in field service. Need date codes 2020 or newer with full COC traceability.',
                [['OEM-EX-1178', 'oem_excess', 860, 24.90, 4, '2322', true, 'Factory-sealed OEM excess, X-Ray and decap report available on request.'], ['ACH-EU-032', 'authorized_channel', 240, 28.50, 7, '2114', true, 'Authorized channel remaining allocation; full chain of custody.']],
            ],
            [
                'CX-2026-0002', $user?->id, 'Elena Vasquez', 'elena.vasquez@apexindustrial.com', 'Apex Industrial Automation',
                'LM2576T-5.0', 'Texas Instruments', 'LM2576T-5.0', 5000, 2.4000, '2026-02-28', 'standard', 'eol', 'quoted',
                'Last-time-buy gap for 24V industrial power modules. Please also indicate if LM2576HVT-5.0 is available.',
                [['OEM-EX-1042', 'oem_excess', 4200, 2.85, 3, '2403', true, 'Anonymous OEM excess lot, factory-sealed with COC.'], ['FS-EU-088', 'factory_surplus', 1200, 3.10, 5, '2211', true, 'European factory surplus, sample electrical test passed.']],
            ],
            [
                'CX-2026-0003', $user?->id, 'Marcus Lind', 'm.lind@nordicmedical.se', 'Nordic Medical Systems',
                'TMS320F2812PGFA', 'Texas Instruments', 'TMS320F2812PGFA', 250, 40.0000, '2026-04-10', 'production_stop', 'obsolete', 'sourcing',
                'Production line stopped; need authenticated originals. Counterfeit screening mandatory prior to shipment.',
                [['OEM-EX-1204', 'oem_excess', 310, 42.00, 5, '2018', true, 'Decap and X-Ray completed at independent lab; full report under NDA.'], ['VB-APAC-077', 'verified_broker', 95, 47.50, 3, '1832', true, 'Screened stock with sample functional test.']],
            ],
            [
                'CX-2026-0004', null, 'Priya Raman', 'priya@heliosrail.com', 'Helios Rail Controls',
                'XC95144XL-10TQG100C', 'AMD (Xilinx)', 'XC95144XL-10TQG100C', 400, 25.0000, '2026-05-01', 'urgent', 'obsolete', 'sourcing',
                'Rail signalling spare-parts program. RoHS documentation required.',
                [['OEM-EX-1408', 'oem_excess', 480, 27.60, 4, '2216', true, 'Verified OEM excess with X-Ray, decap, and RoHS certificate.']],
            ],
            [
                'CX-2026-0005', null, 'David Chen', 'david.chen@meridiantest.com', 'Meridian Test Instruments',
                'MAX3232CPE', 'Analog Devices', 'MAX3232CPE', 8000, 1.5500, '2026-03-30', 'standard', 'eol', 'quoted',
                'Through-hole requirement — cannot migrate to SOIC at this stage.',
                [['OEM-EX-1311', 'oem_excess', 9800, 1.69, 3, '2351', true, 'Large factory-sealed OEM excess lot; competitive volume pricing.'], ['FS-APAC-309', 'factory_surplus', 4600, 1.82, 6, '2024', true, 'Additional verified factory surplus available.']],
            ],
            [
                'CX-2026-0006', null, 'Sofia Moretti', 's.moretti@voltec.it', 'Voltec Power Electronics',
                'S29GL128P90TFIR20', 'Infineon Technologies', 'S29GL128P90TFIR20', 1800, 10.5000, '2026-06-15', 'standard', 'eol', 'open',
                'Open to verified S29GL128S90TFI020 drop-in with engineering sign-off.',
                [['FS-APAC-412', 'factory_surplus', 2100, 12.40, 5, '2250', true, 'Original P-series factory surplus with RoHS and date code certificate.']],
            ],
            [
                'CX-2026-0007', null, 'James Okafor', 'james@aurioncontrols.co.uk', 'Aurion Controls',
                'MAX691ACPE', 'Analog Devices', 'MAX691ACPE', 300, 9.0000, '2026-04-20', 'urgent', 'obsolete', 'sourcing',
                'Legacy battery-backed SRAM supervisor; SOIC alternative under review.',
                [['VB-EU-411', 'verified_broker', 310, 10.90, 5, '1940', true, 'Screened original DIP-16 stock with sample test report.']],
            ],
            [
                'CX-2026-0008', null, 'Hannah Weber', 'h.weber@kinetik.de', 'Kinetik Messtechnik',
                'CY7C68013A-128AXC', 'Infineon Technologies', 'CY7C68013A-128AXC', 900, 12.0000, '2026-05-20', 'standard', 'hard_to_find', 'quoted',
                'USB acquisition boards; preference for 2022+ date codes.',
                [['OEM-EX-1522', 'oem_excess', 1750, 13.70, 3, '2342', true, 'Anonymous OEM excess lot, recent date code.'], ['FS-EU-266', 'factory_surplus', 620, 14.35, 6, '2133', true, 'Factory-sealed European surplus.']],
            ],
            [
                'CX-2026-0009', null, 'Kenji Sato', 'k.sato@shinwa-systems.jp', 'Shinwa Systems',
                'ATmega128A-AU', 'Microchip Technology', 'ATmega128A-AU', 3000, 7.2000, '2026-07-01', 'standard', 'hard_to_find', 'fulfilled',
                'Scheduled build for legacy controller; NRND allocation secured.',
                [['FS-EU-144', 'factory_surplus', 3400, 8.15, 5, '2309', true, 'Factory surplus allocated and shipped under NDA.']],
            ],
            [
                'CX-2026-0010', null, 'Rachel Novak', 'rnovak@stratusaero.com', 'Stratus Aerospace',
                'SPC5121YV500', 'NXP Semiconductors', 'SPC5121YV500', 40, 70.0000, '2026-08-30', 'standard', 'obsolete', 'open',
                'Avionics spares; requiring full traceability and decap verification.',
                [['OEM-EX-1790', 'oem_excess', 64, 78.00, 7, '1836', true, 'Single authenticated OEM excess lot; lab report available under NDA.']],
            ],
        ];

        foreach ($rows as [$reference, $userId, $name, $email, $company, $partNumber, $manufacturer, $matchedPart, $quantity, $target, $neededBy, $urgency, $lifecycleNeed, $status, $notes, $quotes]) {
            $request = SourcingRequest::firstOrCreate(
                ['reference' => $reference],
                [
                    'user_id' => $userId,
                    'contact_name' => $name,
                    'contact_email' => $email,
                    'company' => $company,
                    'part_number' => $partNumber,
                    'manufacturer' => $manufacturer,
                    'part_id' => $parts[$matchedPart]->id,
                    'quantity' => $quantity,
                    'target_price' => $target,
                    'needed_by' => $neededBy,
                    'urgency' => $urgency,
                    'lifecycle_need' => $lifecycleNeed,
                    'notes' => $notes,
                    'status' => $status,
                ]
            );

            foreach ($quotes as [$supplierCode, $sourceType, $qty, $price, $lead, $dateCode, $verified, $quoteNotes]) {
                RequestQuote::firstOrCreate(
                    ['sourcing_request_id' => $request->id, 'supplier_code' => $supplierCode],
                    [
                        'source_type' => $sourceType,
                        'quantity_available' => $qty,
                        'unit_price' => $price,
                        'lead_time_days' => $lead,
                        'date_code' => $dateCode,
                        'is_verified' => $verified,
                        'notes' => $quoteNotes,
                    ]
                );
            }
        }
    }

    private function seedEnrichments(): void
    {
        $examples = [
            [
                'mpn' => 'LM2576T-5.0',
                'manufacturer' => 'Texas Instruments',
                'slug' => 'texas-instruments-lm2576t-5-0',
                'status' => 'enriched',
                'source_type' => 'pdf_datasheet',
                'lifecycle_status' => 'EOL',
                'pcn_eol_notes' => 'TI PCN#20230621001.2 issued EOL notice for standard LM2576 T-series through-hole packages; last time buy window closed Q3 2023.',
                'engineering_summary' => '5V fixed-output 3A step-down switching regulator in TO-220-5. Widely deployed in legacy 24V industrial power rails. Three verified drop-in options and OEM excess lots identified.',
                'pin_to_pin_replacements' => [
                    ['mpn' => 'LM2576HVT-5.0', 'manufacturer' => 'Texas Instruments', 'delta_notes' => '60V input rating, identical TO-220-5 pinout'],
                ],
                'key_specs' => ['Output' => '5V fixed', 'Max Output Current' => '3A', 'Input Range' => '7V – 45V', 'Switching Frequency' => '52kHz', 'Package' => 'TO-220-5'],
                'has_oem_excess' => true,
                'search_hits' => 41,
            ],
            [
                'mpn' => 'MC9S12XEP100MAG',
                'manufacturer' => 'NXP Semiconductors',
                'slug' => 'nxp-semiconductors-mc9s12xep100mag',
                'status' => 'enriched',
                'source_type' => 'oem_excess',
                'lifecycle_status' => 'EOL',
                'pcn_eol_notes' => 'NXP PCN#2024011500 announced end of life for masked ROM and legacy package options; CAG lead-free variant remains NRND.',
                'engineering_summary' => '16-bit HCS12X microcontroller with 1MB Flash, XGATE coprocessor, and 144-LQFP package. High demand in automotive and industrial motor control; authenticated OEM excess is the primary supply path.',
                'pin_to_pin_replacements' => [
                    ['mpn' => 'MC9S12XEP100CAG', 'manufacturer' => 'NXP Semiconductors', 'delta_notes' => 'Lead-free package continuation, same pinout'],
                ],
                'key_specs' => ['Core' => 'HCS12X 16-bit', 'Flash' => '1MB', 'RAM' => '64KB', 'Package' => 'LQFP-144', 'Temperature' => '-40°C to +125°C'],
                'has_oem_excess' => true,
                'search_hits' => 28,
            ],
        ];

        foreach ($examples as $data) {
            PartEnrichment::firstOrCreate(['slug' => $data['slug']], array_merge($data, [
                'is_indexable' => true,
                'enriched_at' => now()->subDays(10),
                'last_requested_at' => now()->subHours(3),
            ]));
        }
    }
}
