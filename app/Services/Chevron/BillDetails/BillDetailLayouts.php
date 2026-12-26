<?php

namespace App\Services\Chevron\BillDetails;

/**
 * The layouts the bill details export can read. To add a customer layout (plan 046, phase 3), write its reader class
 * and add a line here.
 */
final class BillDetailLayouts
{
    /**
     * @return list<BillDetailLayout>
     */
    public static function all(): array
    {
        return [
            new BillDetailLayout('bat', ['British American Tobacco'], ['BRITISH AMERICAN%'], BatBillDetailReader::class),
            new BillDetailLayout('aristopharma', ['Aristo Pharmaceuticals Ltd'], ['ARISTO%'], AristoBillDetailReader::class),
            new BillDetailLayout('beximco', ['Beximco'], ['BEXIMCO%'], BeximcoBillDetailReader::class),
            new BillDetailLayout('dhaka-ice-cream', ['Dhaka Ice Cream'], ['DHAKA ICE%'], DhakaIceCreamBillDetailReader::class),
            new BillDetailLayout('nuvista', ['Nuvista Pharma', 'VISTUBA -BANGLADESH'], ['NUVISTA%', 'VISTUBA%'], NuvistaBillDetailReader::class),
            new BillDetailLayout('dbl-pharma', ['DBL Pharma'], ['DBL%'], DblPharmaBillDetailReader::class),
            new BillDetailLayout('healthcare', ['Health Care'], ['HEALTH CARE%', 'HEALTHCARE%', 'SHELAIDAH%'], HealthcareBillDetailReader::class),
            new BillDetailLayout('nevian', ['Nevian Life_Novertis'], ['NEVIAN%'], NevianBillDetailReader::class),
            new BillDetailLayout('renata', ['Renata PLC'], ['RENATA%'], RenataBillDetailReader::class),
            new BillDetailLayout('padma', ['PADMA'], ['PADMA%'], PadmaBillDetailReader::class),
            new BillDetailLayout('odessa', ['Odessa Fashion Ltd'], ['ODESSA%'], OdessaBillDetailReader::class),
            new BillDetailLayout('small-customers', ['Alpha logistics ltd', 'BARIND MEDICAL COLLEGE& HOSPITAL', 'BRIDGE PHARMA', 'CD Electric (RF)', 'COATS BD LTD', 'CONFIDENCE INFRASTRUCTURE PLC', 'CORTEVA', 'CREDO GLOBAL', 'Coca Cola', 'Connell_Caldic', 'Corporate Station BD', 'DAIKI AXIS BD LTD', 'DSM', 'Dan Foods LTD', 'Denim Agro Chemicals', 'Dupont', 'ETHICAL DRUGS', 'GRAMEEN DANONE FOODS LTD', 'GRAMEEN SHAKTI', 'GSK-HALLEON', 'General Electronics', 'HENGCHEN CONSTRUCTION', 'ICDDRB (NASIR)', 'IMCD', 'INTERSTOFF CLOTHING', 'ITG_NIR COMPRESSOR', 'MALLIK NUR', 'Marico Bangladesh', 'NAFNA', 'NOVATEK PHARMA', 'Naztex Corporaton', 'Orbit Technologies Ltd', 'Pandughar Foods Ltd', 'Peertop Pharma', 'Perfetti Van', 'Q. PAIL LTD', 'RF ENGINEERING CO LTD', 'RX Nutrivet', 'Robi', 'SASHA CORPORATION', 'SOUTH EAST TEXTILE', 'Summit communications Ltd', 'Transcom Distribution Co. Ltd', 'Unicef', 'Unihealth', 'Unimed', 'Union Pharmaceuticals Ltd', 'United Aygaz LPG Ltd', 'Xclusive Can ltd'], ['ALPHA%', 'BARIND%', 'BRIDGE%', 'C. D. ELECTRIC%', 'COATS%', 'CONFIDENCE%', 'CORTEVA%', 'CREDO%', 'COCA%', 'CONNELL%', 'CORPORATE STATION%', 'DAIKI%', 'DSM%', 'DAN FOODS%', 'DANIM%', 'DUPONT%', 'ETHICAL%', 'GRAMEEN DANONE%', 'GRAMEEN SHAKTI%', 'GSK%', 'GENERAL ELECTRONICS%', 'HENGCHEN%', 'ICDDRB%', 'IMCD%', 'INTERSTOFF%', 'ITG%', 'MALIK NUR%', 'MARICO%', 'NAFNA%', 'NOVATEK%', 'NAZTEX%', 'ORBIT%', 'PANDUGHAR%', 'PEERTOP%', 'PERFETTI%', 'Q PAIL%', 'RF ENGINEERING%', 'RX NUTRIVET%', 'ROBI%', 'SASHA%', 'SOUTH EAST TEXTILE%', 'SUMMIT%', 'TRANSCOM%', 'UNICEF%', 'UNIHEALTH%', 'UNIMED%', 'UNION PHARMA%', 'UNITED AYGAZ%', 'UNITED LPG%', 'XCLUSIVE%'], SmallCustomerBillDetailReader::class),
            new BillDetailLayout('nas-freights', ['NAS F&L'], ['NAS FREIGHTS%'], NasFreightsBillDetailReader::class),
            new BillDetailLayout('nas-trading', ['NAS Trading'], ['NAS TRADING%'], NasTradingBillDetailReader::class),
            new BillDetailLayout('radiant', ['Radiant', 'MILLENNIAL PACK'], ['RADIANT%', 'PHARMACIL%', 'JENPHAR%', 'MILLENNIAL%'], RadiantBillDetailReader::class),
            new BillDetailLayout('reckitt', ['Reckitt Benckiser'], ['RECKITT%'], ReckittBillDetailReader::class),
            new BillDetailLayout('smc', ['SMC'], ['SMC%', 'SOCIAL MARKETING%'], SmcBillDetailReader::class),
            new BillDetailLayout('syngenta', ['Syngenta'], ['SYNGENTA%'], SyngentaBillDetailReader::class),
            new BillDetailLayout('everest', ['Everest Pharmaceruticals Ltd', 'EVERST AGROGENICS LTD'], ['EVEREST%'], EverestBillDetailReader::class),
        ];
    }

    /**
     * The layouts a `--customer` option picks: a code (`bat`) or a part of a folder name (`aristo`). All when empty.
     *
     * @return list<BillDetailLayout>
     */
    public static function matching(?string $customer): array
    {
        if ($customer === null || trim($customer) === '') {
            return self::all();
        }

        $wanted = strtolower(trim($customer));

        return array_values(array_filter(
            self::all(),
            fn (BillDetailLayout $layout) => $layout->code === $wanted || str_contains(strtolower($layout->label()), $wanted),
        ));
    }
}
