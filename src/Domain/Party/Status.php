<?php

declare(strict_types=1);

namespace GeorgianTax\Domain\Party;

/** Statuses the Tax Code attaches consequences to. */
enum Status
{
    case VatPayer;
    case Notary;
    case PrivateBailiff;
    case InternationalCompany;          // Art. 23
    case InvestmentCompany;             // Art. 23¹
    case VirtualAssetPlatform;          // Art. 23².1.ა — a virtual asset service provider with the Government's convertible virtual asset trading platform status (from 1 February 2027)
    case VirtualAssetBroker;            // Art. 23².1.ბ — a brokerage company with the status of a broker related to such a platform; 23².1.ბ.ა–ბ.ბ's conditions are the caller's
    case FreeIndustrialZone;            // Art. 25
    case TouristEnterprise;             // Art. 26¹
    case SpecialEnterprise;             // Art. 24² — trade with occupied territories
    case HighMountainEnterprise;        // Art. 8.42 — dated: exempt for 10 years
    case LicensedFinancialInstitution;
    case CreditInstitution;             // bank, credit union, microfinance, lender — Art. 130.8
    case AgriculturalCooperative;       // Art. 130.4¹
    case AgriculturalProducer;          // Art. 82.1.ლ, 82.1.ც
    case GamblingOrganizer;             // Art. 130.9
    case DiplomaticMission;             // Art. 82.1.ა
    case AdministrativeBody;            // Art. 82.1.ჭ
    case BudgetOrganization;            // Art. 31
    case PublicMedicalInstitution;      // Art. 82.2.გ — a medical institution the state or a municipality founded
    case StateFoundedNonProfit;         // Art. 82.1.ბ¹
    case CharityOrganization;           // Art. 32
    case Broker;                        // Art. 154.1.ლ
    case PensionProvider;               // Art. 154.1.ჟ
    case PensionAgency;                 // Art. 154.1.რ
    case Bankrupt;                      // Art. 82.1.ჰ
    case WineOrAgroTourism;             // Art. 88.3 — 700,000 GEL threshold
    case PreferentialTaxJurisdiction;   // Art. 134.1¹
    case RegisteredTaxpayer;            // Art. 154.1.ლ
    case TaxableDealer;                 // VAT Art. 157.ქ, 161² — second-hand, art, antiques
    case ExciseProducer;                // VAT Art. 165.3 — must register before the first supply
    case ElectricityDistributor;        // Art. 309.57 — distributes electricity under the Law on Electricity and Natural Gas; the bankruptcy rules (82.1.ჰ–ჰ¹, 99.1.ფ, 161¹.2, 205.10¹, 206.1.ჰ⁴) do not reach it
    case ListedStateEnterprise;         // Art. 202.2.ბ — a state enterprise the Government names; which ones is for the caller
}
