<?php

namespace facilo\cobroredsys\migrations;

use craft\db\Migration;

class Install extends Migration
{
    public const OPERATIONS = '{{%cobroredsys_operations}}';
    public const REJECTED = '{{%cobroredsys_rejected}}';

    public function safeUp(): bool
    {
        if (!$this->db->tableExists(self::OPERATIONS)) {
            $this->createTable(self::OPERATIONS, [
                'id' => $this->primaryKey(),
                'transactionId' => $this->integer(),
                'orderId' => $this->integer(),
                'gatewayId' => $this->integer()->notNull(),
                'siteId' => $this->integer(),
                'redsysOrder' => $this->string(12)->notNull(),
                'type' => $this->smallInteger()->notNull()->defaultValue(0),
                'amount' => $this->bigInteger()->notNull(),
                'currency' => $this->char(3)->notNull(),
                'method' => $this->string(8)->notNull()->defaultValue('card'),
                'status' => $this->string(8)->notNull()->defaultValue('pending'),
                'dsResponse' => $this->string(12),
                'authCode' => $this->string(12),
                'cardBrand' => $this->string(4),
                'cardCountry' => $this->string(4),
                'signatureVersion' => $this->string(20),
                'test' => $this->boolean()->notNull()->defaultValue(false),
                'heldUntil' => $this->dateTime(),
                'dateCreated' => $this->dateTime()->notNull(),
                'dateUpdated' => $this->dateTime()->notNull(),
                'uid' => $this->uid(),
            ]);
            $this->createIndex(null, self::OPERATIONS, ['gatewayId', 'redsysOrder', 'type']);
            $this->createIndex(null, self::OPERATIONS, ['redsysOrder']);
            $this->createIndex(null, self::OPERATIONS, ['dateCreated']);
        }
        if (!$this->db->tableExists(self::REJECTED)) {
            $this->createTable(self::REJECTED, [
                'id' => $this->primaryKey(),
                'gatewayId' => $this->integer(),
                'siteId' => $this->integer(),
                'redsysOrder' => $this->string(40),
                'reason' => $this->string(20)->notNull(),
                'dateCreated' => $this->dateTime()->notNull(),
                'dateUpdated' => $this->dateTime()->notNull(),
                'uid' => $this->uid(),
            ]);
            $this->createIndex(null, self::REJECTED, ['dateCreated']);
        }

        return true;
    }

    public function safeDown(): bool
    {
        $this->dropTableIfExists(self::REJECTED);
        $this->dropTableIfExists(self::OPERATIONS);

        return true;
    }
}
