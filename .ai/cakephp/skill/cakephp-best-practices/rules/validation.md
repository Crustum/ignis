# Validation & application rules best practices

Book: [Validating Data](https://book.cakephp.org/5/en/orm/validation.html) · [Validation](https://book.cakephp.org/5/en/core-libraries/validation.html)

## Define validators on the table

Put field validation in `validationDefault()` (and additional named sets) on the Table. Validate when building entities from request data — not with ad hoc checks scattered in controllers.

Incorrect:
```php
public function add(): void
{
    $data = $this->getRequest()->getData();
    if (empty($data['title'])) {
        $this->Flash->error('Title required');

        return;
    }
    $article = $this->Articles->newEntity($data);
    $this->Articles->save($article);
}
```

Correct:
```php
use Cake\Validation\Validator;

public function validationDefault(Validator $validator): Validator
{
    $validator
        ->requirePresence('title', 'create')
        ->notEmptyString('title');

    $validator
        ->allowEmptyString('link')
        ->add('link', 'valid-url', ['rule' => 'url']);

    return $validator;
}

// Controller
$article = $this->Articles->newEntity($this->getRequest()->getData());
if ($article->getErrors()) {
    // redisplay form with errors
}
```

## Use named validation sets when contexts differ

Create/update/signup often need different presence rules. Pass `validate` to `newEntity()` / `patchEntity()`.

```php
public function validationUpdate(Validator $validator): Validator
{
    $validator
        ->notEmptyString('title', __('You need to provide a title'))
        ->notEmptyString('body', __('A body is required'));

    return $validator;
}

$article = $articles->patchEntity($article, $data, [
    'validate' => 'update',
]);
```

Per-association validators:

```php
$article = $articles->patchEntity($article, $data, [
    'validate' => 'update',
    'associated' => [
        'Users' => ['validate' => 'signup'],
        'Comments' => ['validate' => 'custom'],
    ],
]);
```

## Combine validators instead of duplicating rules

```php
public function validationHardened(Validator $validator): Validator
{
    $validator = $this->validationDefault($validator);
    $validator->add('password', 'length', [
        'rule' => ['minLength', 12],
    ]);

    return $validator;
}
```

## Prefer application rules for domain constraints

Validators check request shape. RulesChecker enforces uniqueness, foreign keys, and workflow against application state on `save()` / `delete()`.

```php
use Cake\ORM\RulesChecker;

public function buildRules(RulesChecker $rules): RulesChecker
{
    $rules->add($rules->isUnique(['email']));
    $rules->add($rules->existsIn('article_id', 'Articles'));

    $rules->add($this->isValidState(...), 'validState', [
        'errorField' => 'status',
        'message' => 'This invoice cannot be moved to that status.',
    ]);

    return $rules;
}
```

## Never mass-assign unvalidated request bags blindly

Pass request data through `newEntity()` / `patchEntity()` so validation, accessible fields, and association options apply. Do not bypass the Table and write arbitrary request keys onto entities without those guards.

Incorrect:
```php
$article = $this->Articles->get($id);
$article->set($this->getRequest()->getData());
$this->Articles->save($article);
```

Correct:
```php
$article = $this->Articles->get($id);
$article = $this->Articles->patchEntity($article, $this->getRequest()->getData());
$this->Articles->save($article);
```

Check `$entity->getErrors()` after patch/save failures and surface them in the form.

## Keep mass assignment aligned — never widen it for convenience

Validated data is not automatically safe for mass assignment. Keep entity `$_accessible` aligned with the operation, and never add a sensitive attribute to validation merely to make assignment convenient. Validation establishes the shape and values of input; it does not itself authorize the user.

## Check prerequisites before cross-field rules

Put multi-field or state-dependent checks in custom validator methods or `buildRules()` callbacks that run after the base rules — and return early when prerequisite fields already failed, so a broken foreign key never triggers an expensive lookup:

```php
public function buildRules(RulesChecker $rules): RulesChecker
{
    $rules->add($this->hasStockForOrder(...), 'stockAvailable', [
        'errorField' => 'quantity',
        'message' => 'Not enough stock for this order.',
    ]);

    return $rules;
}

public function hasStockForOrder(EntityInterface $order, array $options): bool
{
    if ($order->getError('product_id')) {
        return false;
    }

    // ... check stock only when product_id itself is valid
    return true;
}
```
