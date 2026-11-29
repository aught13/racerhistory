<?php
declare(strict_types=1);

namespace App\Model\Table;

use App\Service\BaseballSoftballStatFields;
use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 * @extends \Cake\ORM\Table<array{Timestamp: \Cake\ORM\Behavior\TimestampBehavior}>
 */
abstract class AbstractBaseballSoftballStatsTable extends Table
{
    protected const TABLE_NAME = '';
    protected const OWNER_FIELD = '';
    protected const OWNER_ASSOCIATION = '';
    protected const HAS_ROLLUP_FLAG = false;

    /**
     * @param array $config Runtime configuration.
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable(static::TABLE_NAME);
        $this->setPrimaryKey('id');
        $this->addBehavior('Timestamp', [
            'created' => 'created_at',
            'modified' => 'updated_at',
        ]);
        $this->belongsTo(static::OWNER_ASSOCIATION, [
            'foreignKey' => static::OWNER_FIELD,
            'joinType' => 'LEFT',
        ]);
    }

    /**
     * @param \Cake\Validation\Validator $validator Validator instance.
     * @return \Cake\Validation\Validator
     */
    public function validationDefault(Validator $validator): Validator
    {
        $validator
            ->integer(static::OWNER_FIELD)
            ->requirePresence(static::OWNER_FIELD, 'create')
            ->notEmptyString(static::OWNER_FIELD);

        foreach (BaseballSoftballStatFields::COLUMNS as $field) {
            $validator
                ->integer($field)
                ->allowEmptyString($field);
        }

        if (static::HAS_ROLLUP_FLAG) {
            $validator
                ->boolean('season_totals_applied')
                ->requirePresence('season_totals_applied', 'create')
                ->inList('season_totals_applied', [false, true]);
        }

        return $validator;
    }

    /**
     * @param \Cake\ORM\RulesChecker $rules The rules object to be modified.
     * @return \Cake\ORM\RulesChecker
     */
    public function buildRules(RulesChecker $rules): RulesChecker
    {
        $rules->add($rules->existsIn([static::OWNER_FIELD], static::OWNER_ASSOCIATION));

        return $rules;
    }
}
