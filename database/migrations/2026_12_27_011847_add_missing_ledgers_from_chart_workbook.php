<?php

use App\Models\Chevron\ChevronCustomer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Adds what the group chart workbook (sheet All_CHEV_COA, 2026-12-27) has and the chart of accounts lacked.
 *
 * - Payable ledgers are added one per supplier row, with no link to a supplier record.
 * - Rows whose workbook code cannot be used (none, nine digits, used twice) get a free code of their group.
 * - A ledger whose name already exists in its group is not added again, so a second run adds nothing.
 */
return new class extends Migration
{
    /** Creation time of every row made here, so down() removes those and no other. */
    private const STAMP = '2026-12-27 01:18:47';

    /** Group whose ledgers are suppliers. */
    private const SUPPLIER_GROUP = '020101';

    /** Spelling corrected in the workbook. */
    private const WRONG_NAME = 'MBL_MARIKO BANGLADESH';

    private const RIGHT_NAME = 'MBL_MARICO BANGLADESH';

    /**
     * Customers of the workbook that did not exist. "ledger" is the workbook name of the ledgers in "roles"; the
     * customer's other ledger keeps the customer's name.
     */
    private const CUSTOMERS = [
        [
            'name'    => 'A Z FOOD TECH. LTD.',
            'address' => 'BORO MONOHORIA ATI BAZAR, KERANIGONG, DHAKA-1312',
            'ledger'  => 'A Z FOOD TECH. LTD._BORO MONOHORIA ATI BAZAR, KERANIGONG, DHAKA-1312_Import',
            'roles'   => ['receivable', 'advance'],
        ],
        [
            'name'    => 'SQUARE PHARMACEUTICALS KENYA EPZ LIMITED',
            'address' => null,
            'ledger'  => 'SQUARE PHARMACEUTICALS KENYA EPZ LIMITED_Export',
            'roles'   => ['advance'],
        ],
    ];

    /** Group code => [ledger code => ledger name]. */
    private const LEDGERS = [
        '020101' => [
            '0201010001' => 'Linkers Travels (Pvt) Ltd.',
            '0201010002' => 'Reliance Insurance Plc.',
            '0201010003' => 'A4B Advertising For Business',
            '0201010004' => 'Techno Care Computers Ltd.',
            '0201010005' => 'Valorous Tours & Travels Services',
            '0201010006' => 'Charuta Private Limited',
            '0201010007' => 'Exord Online-SME',
            '0201010008' => 'Eerna',
            '0201010009' => 'Maa Computer',
            '0201010010' => 'Progress',
            '0201010011' => 'Meem Thai Aluminium Fabricators',
            '0201010012' => 'Bangladesh Brush Industries Ltd.',
            '0201010013' => 'Super Brand Electronics',
            '0201010014' => 'M/S. New Rupali Carrier',
            '0201010015' => 'Crystal Insurance PLC',
            '0201010016' => 'MR. BAKER CAKE & PASTRY SHOP LTD',
            '0201010017' => 'BROTHERS ENTERPRISE',
            '0201010018' => 'NABIL TRANSPORT',
            '0201010019' => 'HOTEL SWISS GARDEN INTERNATIONAL',
            '0201010020' => 'RODRO ENTERPRISE',
            '0201010021' => 'HEAVEN CAR HOUSE',
            '0201010022' => 'DHAKA CAR EXPRESS',
            '0201010023' => 'Abu Hanif MD. Abdullah',
            '0201010024' => 'NAS Freights & logistics Ltd_339/B (8th Floor), Impulse Hospital Road, Tejgaon I/A, Dhaka-1208, Bangladesh',
            '0201010025' => 'RISHAN ENTERPRISE',
            '0201010026' => 'SILVER BRICKS ARCHITECTURE & INTERIOR DEFINITION OF AESTHETICS',
            '0201010027' => 'ISLAM AND SONS Apt#GB/2, House#09, Road#113, Gulshan-2, Dhaka-1212',
            '0201010028' => 'STAR TECH LTD.',
            '0201010029' => 'PARICHAYA',
            '0201010030' => 'RYANS COMPUTER LIMITED',
            '0201010031' => 'GLOBAL TRADE INTERNATIONAL',
            '0201010032' => 'ORICENT COMPUTERS',
            '0201010033' => 'ROYAL LIVING HOTEL & SUITES',
            '0201010034' => 'ORCHID BUSINESS HOTEL',
            '0201010035' => 'CHEVRON LINES (C&F) LTD_T',
            '0201010036' => 'DAN FOODS LTD.',
            '0201010037' => 'CARCOPOLO',
            '0201010038' => 'NEW ROYEL TRANSPORT SERVICE',
            '0201010039' => 'AHEMAD AUTOMOBILE',
            '0201010040' => 'DHRUBA RENT A CAR',
            '0201010041' => 'NEWTON SCIENTIFIC CO.',
            '0201010042' => 'TRANSCOM DISTRIBUTION CO. LTD',
            '0201010043' => 'NATURA CARE LIMITED. 32/1, DILU ROAD, NE, DHK, 1000',
            '0201010044' => 'AIRASTRA',
            '0201010045' => 'CREDIT RATING AGENCY OF BANGLADESH LTD_DH Tower, Level-15, 6 Panthapath, Dhaka-1215',
            '0201010046' => 'NEW ABIR ENTERPRISE',
            '0201010047' => 'CHEVRON LINES (C&F) LTD_339/B (8th Floor), Impulse Hospital Road, Tejgaon I/A, Dhaka-1208, Bangladesh',
            '0201010048' => 'MAYER DOA TRANSPORT & FRUZEN.',
            '0201010049' => 'NEW HOQUE TRANSPORT',
            '0201010050' => 'SARKAR TRANSPORT',
            '0201010051' => 'MS. KALUSHAH TRANSPORT',
            '0201010052' => 'M/S CHOWDHURY TRADERS TRANSPORT',
            '0201010053' => 'MEVISE CARRIERS TRANSPORT',
            '0201010054' => 'RISHAN TRANSPORT',
            '0201010055' => 'SAHARA TRANSPORT',
            '0201010056' => 'PROGATI ART PRESSMS PRINTING',
            '0201010057' => 'ALIF ENTERPRISE TRANSPORT',
            '0201010058' => 'NAVANA CNG LIMITED',
            '0201010059' => 'MOZUMDER TRANSPORT AGENCY',
            '0201010060' => 'CHITTAGONG ONLINE LIMITED',
            '0201010061' => 'METRO COMPUTER',
            '0201010062' => 'IT SOLUTION',
            '0201010063' => 'TECHNO ELECTRONICS',
            '0201010064' => 'JCTRANS CO., LTD. FLOOR-24, FENGYUE TOWER, 9 CHANGJIANG EAST RD, ZHONGSHAN DISTRICT, DALIAN, CHINA',
            '0201010065' => 'M/S NEW KARIM CARRIER SERVICES',
            '0201010066' => 'JBL LOGISTICS SERVICES',
            '0201010067' => 'NAYEMA ENTERPRISE',
            '0201010068' => 'BUSINESS VISION',
            '0201010069' => 'M/S NAYEEM SHIPPING LINES. 64-68, North Kamalapur, Eastern Commercial Complex, Room-117, Dhaka-1217',
            '0201010070' => 'M.M._ELECTRONICS',
            '0201010071' => 'BANGLADESH SUPPLIERS',
            '0201010072' => 'ROBIUL TRANSPORT AGENCY_Export',
            '0201010073' => 'J-FREIGHT LOGISTICS_Export',
            '0201010074' => 'Bhuiyan Cargo Service',
            '0201010075' => 'GBX LOGISTICS LIMITED_Export',
            '0201010076' => 'ROYAL SHIPPING SERVICES LTD_Export',
            '0201010077' => 'MSC MEDITERRANEAN SHIPPING COMPANY BANGLADESH LTD_Export',
            '0201010078' => 'JBL ENTERPRISE',
            '0201010079' => 'T.H.I LOGISTICS (S) PTE. LTD_Export',
            '0201010080' => 'POPULAR PLASTIC & PACKAGING_Export',
            '0201010081' => 'Four Star Logistic',
            '0201010082' => 'Sharothi Logistics Ltd.',
            '0201010083' => 'BROTHERS ENTERPRISE_Export',
            '0201010084' => 'RISHAN ENTERPRISE_Export',
            '0201010085' => 'SHAHNAZ ENTERPRISE',
            '0201010086' => 'BADAL AND COMPANY_Export',
            '0201010087' => 'SN ENTERPRISE',
            '0201010088' => 'SPEED MARK TRANSPORTATION (BD) LTD._Export',
            '0201010089' => 'SKY LOGISTICS (BD) LTD._Export',
            '0201010090' => 'CONTAINER TRANSPORTATION SERVICES LTD_Export',
            '0201010091' => 'SONALI TYPEWRITER SERVICE_Export',
            '0201010092' => 'CONTINENTAL TRADERS (BD) LIMITED_Export',
            '0201010093' => 'CONTINENTAL TRADERS_Export',
            '0201010094' => 'SHAHIN & BADSHA ENTERPRISE',
            '0201010095' => 'M/S ASHRAF AHMED (DIHAN) PARIBAHAN',
            '0201010096' => 'INSAF LOGISTICS LTD.',
            '0201010097' => 'M/S. SORKAR PORIBOHON SOGSTA',
            '0201010098' => 'PIL BANGLADESH LIMITED_Export',
            '0201010099' => 'SA FURNITURE_849 Shewrapara (Metro Rail Station South Side Metro Piler No-317/319 East Side) Mirpur Dhaka-1216',
            '0201010100' => 'JANCO INTERNATIONAL FREIGHT (CHINA) LIMITED -NINGBO BRANCH C/O:JFS LTD_Import',
            '0201010101' => 'UNITEX INTL FORWARDING SHENZHEN LTD_Import',
            '0201010102' => 'CENTRAL CONTINENT SDN BHD_Import',
            '0201010103' => 'SHENZHEN YDMT SHIPPING CO.,LTD. WINCO_Import',
            '0201010104' => 'TRANSCARGO WORLDWIDE (M) SDN BHD_Import',
            '0201010105' => 'PRIME AVIATION LIMITED_Export',
            '0201010106' => 'Ms. Sorifa Khatun_Car Rent',
            '0201010107' => 'FALCON LOGISTICS SOLUTION CO. LTD_Export',
            '0201010108' => 'FAMFA SOLUTION LTD_Export',
            '0201010109' => 'CHEVRON LINES (C&F) LTD_339/B (8th Floor), Impulse Hospital Road, Tejgaon I/A, Dhaka-1208, Bangladesh_Export',
            '0201010110' => 'ICON FREIGHT SERVICES_Export',
            '0201010111' => 'SEATRANZ FORWARDER BD LTD_Export',
            '0201010112' => 'DULAL DAS',
            '0201010113' => 'NAS Freights & logistics Ltd_339/B (8th Floor), Impulse Hospital Road, Tejgaon I/A, Dhaka-1208, Bangladesh_Export',
            '0201010114' => 'M/S SHAKIL TRANSPORT SERVICE_439, Abul Kashem Market (1st Floor)',
            '0201010115' => 'BENGAL AIRLIFT LIMITED_Export',
            '0201010116' => 'MOKKA-MADINA ENTERPRISE',
            '0201010117' => 'ALL_ALPHA LOGISTICS LTD.',
            '0201010118' => 'SAMAD REFRIGERATION & ELECTRICAL WORKS',
            '0201010119' => 'APL (BANGLADESH) PVT. LTD._Export',
            '0201010120' => 'ROBIUL TRANSPORT AGENCY',
            '0201010121' => 'BRB CABLE INDUSTRIES LTD. Boropool Sales Center, H#12, L#5, R#1, B#L, Agrabad Access, Halishahar, CTG',
            '0201010122' => 'MARINE COMMERCIAL CORPORATION, 263, Jubilee Road, Tinpoter Matha, Near kader Tower, CTG',
            '0201010123' => 'TOTAL CARGO MANAGEMENT LIMITED_Export',
            '0201010124' => 'SITC BANGLADESH LIMITED_Export',
            '0201010125' => 'PIONEER INSURANCE PLC_Export',
            '0201010126' => 'ALL IT',
            '0201010127' => 'CROWN LOGISTICS LTD_Export',
            '0201010128' => 'NABIL TRANSPORT_Export',
            '0201010129' => 'EV CARGO GMBH_Import',
            '0201010130' => 'QUALITY ACCESS GLOBAL LOGISTICS CO., LTD._Import',
            '0201010131' => 'HDC GLOBAL LOGISTICS PRIVATE LTD._Import',
            '0201010132' => 'BDP (MALAYSIA)SDN BHD._Import',
            '0201010133' => 'GALAXY FREIGHT PVT.LTD._Import',
            '0201010134' => 'MAHBUB ELECTRONICS',
            '0201010135' => 'MUJIBUR RAHMAN',
            '0201010136' => 'TEAM GLOBAL LOGISTICS BD (PVT) LTD_Import',
            '0201010137' => 'KD SHIPPING AGENCIES_Export',
            '0201010138' => 'SYSPROMARK_Export',
            '0201010139' => 'CLASSIC FREIGHT LTD_Export',
            '0201010140' => 'FAIR DEAL SHIPPING LTD_Export',
            '0201010141' => 'NAS Freights & logistics Ltd_339/B (8th Floor), Impulse Hospital Road, Tejgaon I/A, Dhaka-1208, Bangladesh_Import',
            '0201010142' => 'NEW ROYEL TRANSPORT SERVICE_Export',
            '0201010143' => 'TUSHAR ENTERPRISE',
            '0201010144' => 'ACE AVIATION SERVICES LTD_Export',
            '0201010145' => 'MD. ZAHID HOSSAIN_NAS Freights & logistics Ltd_Warehouse',
            '0201010146' => 'RHYTHM TOURS AND TRAVEL LTD._Export',
            '0201010147' => 'JM PACKERS & LOGISTICS_Export',
            '0201010148' => 'KUENER+NAGEL_Export',
            '0201010149' => 'SIA INTERNATIONAL LOGISTICS_Import',
            '0201010150' => 'UNIFRET INTERNATIONAL SRL_Import',
            '0201010151' => 'TIME GLOBAL SHIPPING PVT LTD_Import',
            '0201010152' => 'INTERFRACHT JAPAN K.K._Import',
            '0201010153' => 'DART GLOBAL LOGISTICS (PVT) LTD_Export',
            '0201010154' => 'NORDIC TRANSPORT GROUP_Export',
            '0201010155' => 'MEVISE CARRIERS TRANSPORT_Export',
            '0201010156' => 'NEW ABIR ENTERPRISE_Export',
            '0201010157' => 'OCEAN NETWORK EXPRESS (BANGLADESH) LTD._Export',
            '0201010158' => 'FASTER NET COMMUNICATION',
            '0201010159' => 'GOLDEN TRADING',
            '0201010160' => 'SPIRIT AVIATION LIMITED_Export',
            '0201010161' => 'M/S. SAMKAN PARIBAHAN TRADE SYNDICATE',
            '0201010162' => 'X-IM LOGISTIC _Export',
            '0201010163' => 'GLOBE FORWARDING & FREIGHT LTD_Export',
        ],
        '020102' => [
            '0201020001' => 'SJIBPLC_Bai-Muajjal Commercial TR (Revolving)',
            '0201020002' => 'SJIBPLC_Murabaha Post Import TR (Trvolbing)',
            '0201020003' => 'Acceptance Loan For Ab Bank',
            '0201020004' => 'Acceptance Loan For Mbl Bank',
            '0201020005' => 'Ifdbcific Bank',
        ],
        '020104' => [
            '0201040003' => 'Interest Payable',
        ],
        '020109' => [
            '0201090001' => 'Provident Fund Loan - Payable',
        ],
        '030302' => [
            '0303020004' => 'A.H.M. Abdullah (Share Capital)',
            '0303020005' => 'Bishnu Pada Day (Share Capital)',
            '0303020006' => 'Zhuma Day (Share Capital)',
            '0303020007' => 'Moudud Ahmed (Share Capital)',
        ],
        '060101' => [
            '0601010022' => '0820_102000_840_Chevron Lines (C&F) Ltd._Sonali_Bank_CTG_Port_Corporate_Branch',
            '0601012021' => '1255-285306-001_NAS FREIGHTS AND LOGISTICS LIMITED_City_Bank_PLC_CD_Gulshan_Branch',
        ],
    ];

    public function up(): void
    {
        DB::transaction(function (): void {
            foreach (self::LEDGERS as $groupCode => $ledgers) {
                $this->addLedgers((string) $groupCode, $ledgers);
            }

            $this->rename(self::WRONG_NAME, self::RIGHT_NAME);
            $this->addCustomers();
        });
    }

    /**
     * The two customers stay, because they may be in use by now. Deleting one on the Customers page removes its ledgers.
     * A ledger with a voucher entry or a party link stays too.
     */
    public function down(): void
    {
        DB::transaction(function (): void {
            DB::table('acc_accounts')
                ->where('created_at', self::STAMP)
                ->whereNotIn('id', DB::table('acc_voucher_lines')->select('account_id'))
                ->whereNotIn('id', DB::table('acc_party_ledgers')->select('account_id'))
                ->delete();

            $this->rename(self::RIGHT_NAME, self::WRONG_NAME);
        });
    }

    /**
     * @param  array<int|string, string>  $ledgers  ledger code => name
     */
    private function addLedgers(string $groupCode, array $ledgers): void
    {
        $group = DB::table('acc_accounts')->where('code', $groupCode)->where('is_group', true)->first();
        if (! $group) {
            return;
        }

        foreach ($ledgers as $code => $name) {
            if (DB::table('acc_accounts')->where('parent_id', $group->id)->where('name', $name)->exists()) {
                continue;
            }

            DB::table('acc_accounts')->insert([
                'parent_id'    => $group->id,
                'code'         => $this->freeCode($group, (string) $code),
                'name'         => $name,
                'level'        => 4,
                'type'         => $group->type,
                'nature'       => $group->nature,
                'is_group'     => false,
                'is_cash_bank' => false,
                'party_type'   => $groupCode === self::SUPPLIER_GROUP ? 'supplier' : null,
                'is_active'    => true,
                'created_at'   => self::STAMP,
                'updated_at'   => self::STAMP,
            ]);
        }
    }

    /**
     * The wanted code, or the next one of the group when another ledger has it.
     */
    private function freeCode(object $group, string $code): string
    {
        if (! DB::table('acc_accounts')->where('code', $code)->exists()) {
            return $code;
        }

        $serial = (int) substr((string) DB::table('acc_accounts')->where('parent_id', $group->id)->max('code'), strlen($group->code));

        do {
            $code = $group->code.str_pad((string) ++$serial, 4, '0', STR_PAD_LEFT);
        } while (DB::table('acc_accounts')->where('code', $code)->exists());

        return $code;
    }

    private function rename(string $from, string $to): void
    {
        // "_" is a wildcard to LIKE, so the exact start of the name is checked below.
        $ledgers = DB::table('acc_accounts')->where('level', 4)->where('name', 'like', $from.'%')->get(['id', 'name']);

        foreach ($ledgers as $ledger) {
            if (str_starts_with($ledger->name, $from)) {
                DB::table('acc_accounts')->where('id', $ledger->id)->update(['name' => $to.substr($ledger->name, strlen($from))]);
            }
        }
    }

    /**
     * A customer is added through the model, so the customer gets the ledgers, prefix and numbering every customer gets.
     */
    private function addCustomers(): void
    {
        if (DB::table('acc_accounts')->whereIn('code', ['010204', '020106'])->where('is_group', true)->count() < 2) {
            return;
        }

        foreach (self::CUSTOMERS as $row) {
            if (DB::table('chevron_customers')->where('name', $row['name'])->exists()) {
                continue;
            }

            $customer = ChevronCustomer::create([
                'id_prefix'   => 'CUS-',
                'customer_id' => ChevronCustomer::generateCustomerId('CUS-'),
                'name'        => $row['name'],
                'address'     => $row['address'],
                'status'      => 'Active',
            ]);

            $links = DB::table('acc_party_ledgers')->where('party_type', 'customer')->where('party_id', $customer->id)->get();
            // The observer only logs a failure, which would leave a customer without ledgers.
            if ($links->count() < 2) {
                throw new RuntimeException("Ledgers of {$row['name']} were not created. See the log.");
            }

            DB::table('acc_accounts')
                ->whereIn('id', $links->whereIn('role', $row['roles'])->pluck('account_id'))
                ->update(['name' => $row['ledger']]);
        }
    }
};
