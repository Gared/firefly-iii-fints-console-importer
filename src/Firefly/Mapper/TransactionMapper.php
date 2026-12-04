<?php

declare(strict_types=1);

namespace Gared\FireflyImporter\Firefly\Mapper;

use DateTime;
use DateTimeInterface;
use Exception;
use Fhp\Action\GetDepotAufstellung;
use Fhp\Model\StatementOfAccount\Transaction;
use Fhp\Segment\SAL\HISAL;
use Gared\FireflyImporter\Config\Parser\Account;
use Gared\FireflyImporter\FinTS\StructuredDescriptionCodes;
use Gared\FireflyImporter\Firefly\Model\AccountType;
use Gared\FireflyImporter\Firefly\Model\FireflyAccount;
use Gared\FireflyImporter\Firefly\Model\Transaction as FireflyTransaction;
use RuntimeException;

class TransactionMapper
{
    private const string IBAN_REGEX = '/([A-Z]{2}[0-9]{2}[A-Z0-9]+)/';

    /**
     * @param list<FireflyAccount> $assetAccounts
     */
    public function mapFromBankTransaction(Transaction $transaction, Account $account, array $assetAccounts): FireflyTransaction
    {
        $type = match ($transaction->getCreditDebit()) {
            Transaction::CD_CREDIT => 'deposit',
            Transaction::CD_DEBIT => 'withdrawal',
            default => throw new Exception('Unknown transaction type: ' . $transaction->getCreditDebit()),
        };

        $sourceAccount = $this->getFireflyAccount($account, $assetAccounts, $transaction, $type, 'source');
        $destinationAccount = $this->getFireflyAccount($account, $assetAccounts, $transaction, $type, 'destination');

        if ($transaction->getBookingDate() === null) {
            throw new RuntimeException('No booking date in transaction set. Unable to forward transaction to firefly');
        }

        if ($sourceAccount->type === AccountType::Asset && $destinationAccount->type === AccountType::Asset) {
            $type = 'transfer';
        }

        return new FireflyTransaction(
            type: $type,
            date: $transaction->getBookingDate()->format(DateTimeInterface::ATOM),
            amount: (string) $transaction->getAmount(),
            description: $this->getDescription($transaction),
            currencyCode: $transaction->getStructuredDescription()['CURR'] ?? null,
            sourceId: $sourceAccount->id,
            sourceName: $sourceAccount->name,
            sourceIban: $sourceAccount->iban,
            destinationId: $destinationAccount->id,
            destinationName: $destinationAccount->name,
            destinationIban: $destinationAccount->iban,
            notes: 'Created by fints-console-importer',
            sepaCtId: $transaction->getEndToEndID(),
            sepaDb: $transaction->getStructuredDescription()[StructuredDescriptionCodes::Mandatsreferenznummer->value] ?? null,
            sepaCi: $transaction->getStructuredDescription()[StructuredDescriptionCodes::CreditorIdentifier->value] ?? null,
            bookDate: $transaction->getValutaDate()?->format(DateTimeInterface::ATOM),
        );
    }

    public function mapFromBankBalance(float $correctionAmount, HISAL $balance, Account $account): FireflyTransaction
    {
        $fakeAccount = new FireflyAccount(
            name: 'Cash account',
        );

        if ($correctionAmount > 0) {
            $type = 'deposit';
            $destinationAccount = new FireflyAccount(
                id: $account->fireflyAccountId,
            );
            $sourceAccount = $fakeAccount;
        } else {
            $type = 'withdrawal';
            $correctionAmount *= -1;
            $sourceAccount = new FireflyAccount(
                id: $account->fireflyAccountId,
            );
            $destinationAccount = $fakeAccount;
        }

        $transactionDate = $balance->getBuchungszeitpunkt()?->asDateTime() ?? new DateTime();

        $notes = 'Balance: ' . $balance->getGebuchterSaldo()->getAmount();

        return new FireflyTransaction(
            type: $type,
            date: $transactionDate->format(DateTimeInterface::ATOM),
            amount: (string) $correctionAmount,
            description: 'Update current balance',
            sourceId: $sourceAccount->id,
            sourceName: $sourceAccount->name,
            sourceIban: $sourceAccount->iban,
            destinationId: $destinationAccount->id,
            destinationName: $destinationAccount->name,
            destinationIban: $destinationAccount->iban,
            notes: $notes,
        );
    }

    public function mapFromBankDepotAufstellung(float $correctionAmount, GetDepotAufstellung $depotAufstellung, Account $account): FireflyTransaction
    {
        $fakeAccount = new FireflyAccount(
            name: 'Cash account',
        );

        if ($correctionAmount > 0) {
            $type = 'deposit';
            $destinationAccount = new FireflyAccount(
                id: $account->fireflyAccountId,
            );
            $sourceAccount = $fakeAccount;
        } else {
            $type = 'withdrawal';
            $correctionAmount *= -1;
            $sourceAccount = new FireflyAccount(
                id: $account->fireflyAccountId,
            );
            $destinationAccount = $fakeAccount;
        }

        $statementOfHoldings = $depotAufstellung->getStatement();

        $notes = '';
        foreach ($statementOfHoldings->getHoldings() as $holding) {
            if ($holding->getName() === null) {
                continue;
            }
            $notes .= mb_trim('|' . $holding->getName()) . '|' . number_format($holding->getAmount() * $holding->getPrice(), 2) . ' ' . $holding->getCurrency() . '|' . PHP_EOL;
        }
        if ($notes !== '') {
            $notes = '|name|balance|' . PHP_EOL . '|-|-|' . PHP_EOL . $notes;
        }

        $transactionDate = $statementOfHoldings->getHoldings()[0]->getDate() ?? new DateTime();

        return new FireflyTransaction(
            type: $type,
            date: $transactionDate->format(DateTimeInterface::ATOM),
            amount: (string) $correctionAmount,
            description: 'Update current balance',
            sourceId: $sourceAccount->id,
            sourceName: $sourceAccount->name,
            sourceIban: $sourceAccount->iban,
            destinationId: $destinationAccount->id,
            destinationName: $destinationAccount->name,
            destinationIban: $destinationAccount->iban,
            notes: $notes,
        );
    }

    private function getDescription(Transaction $transaction): string
    {
        $description = $transaction->getMainDescription();
        if ($description == '') {
            $description = $transaction->getBookingText();
        }

        return $description;
    }

    /**
     * @param list<FireflyAccount> $assetAccounts
     */
    private function getFireflyAccount(Account $account, array $assetAccounts, Transaction $transaction, string $type, string $accountType): FireflyAccount
    {
        if (
            ($accountType === 'source' && $type === 'withdrawal')
            || ($accountType === 'destination' && $type === 'deposit')
        ) {
            return new FireflyAccount(
                id: $account->fireflyAccountId,
                type: AccountType::Asset,
            );
        }

        foreach ($assetAccounts as $assetAccount) {
            if ($assetAccount->iban === $transaction->getAccountNumber()) {
                return new FireflyAccount(
                    id: $assetAccount->id,
                    type: AccountType::Asset,
                );
            }
        }

        return new FireflyAccount(
            iban: $this->getIban($transaction),
            name: $transaction->getName(),
        );
    }

    private function getIban(Transaction $transaction): ?string
    {
        if (preg_match(self::IBAN_REGEX, $transaction->getAccountNumber()) === 1) {
            return $transaction->getAccountNumber();
        }

        return null;
    }
}
