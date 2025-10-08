# AS Product Categories Menu — Changelog

## Version 1.3.0 (2025-10-08)

### Добавлено
- **Автоматическое создание меню** при первой синхронизации
  - Создаёт меню с названием "Product menu (название языка)" для каждого языка Polylang
  - Срабатывает только один раз при первом запуске синхронизации
  - Автоматически привязывает созданные меню к языкам в настройках

- **Кнопка "Sort menu by template"** (Сортировка меню по шаблону)
  - Упорядочивает категории по заранее заданной структуре
  - Удаляет элементы меню, не входящие в предопределённый список
  - Создаёт отсутствующие категории из шаблона
  - Сохраняет иерархию: родительские категории → подкategории

### Изменено
- Обновлён интерфейс администратора:
  - Добавлена средняя кнопка сортировки между синхронизацией и очисткой
  - Обновлено описание действий кнопок
  - Добавлено подтверждение для кнопки сортировки

### Структура шаблона
Категории упорядочиваются по следующей структуре:

1. **ПОПУЛЯРНЫЕ И НОВИНКИ**
   - STARLIGHT BOOST 450
   - EXTREME BEAR
   - SHYSHKI SOLANUM
   - KILLA SWITCH
   - SIBERIA 420
   - VELO GUARDIAN PRO
   - CIGAR
   - FLIGHTRI
   - 24X CENTRAL M.
   - 24X CENTRAL ASH PRO LOST
   - 24X CENTRAL ASH PRO YOMI
   - 24X AGAMA CRYSTALL ORE
   - 24X CRYSTAL SAT
   - VIZZIL UZEIN 5WO
   - АТОЛЛ GRANADA
   - VYPE 4.5 LOGIC
   - IL MAGICO
   - YUREX

2. **ПРОДВИГ POUCHES**
   - KILLA (многократно)
   - KILLA 3XL
   - KILLA MINI
   - KILLA TRUFF
   - KILLA PLUS WINE
   - PABLO (многократно)
   - PABLO MINI
   - PABLO DEW
   - PABLO EXCLUSIVE
   - RICE
   - EXTREME
   - ACTIVE GERMANIUM
   - HAIZA
   - ARES ICE
   - SISENA
   - SHURT
   - VELO
   - WHITE FOX
   - OXYGEN MEDICAL
   - LYNS
   - KLOWPA
   - ACE SUPERWHITE
   - LUNDYS WHITE
   - BLOTER
   - LUNDOPRENE
   - LIFF
   - VOLT

### Технические детали
- Добавлена константа `OPT_AUTO_CREATE` для отслеживания первичного создания меню
- Новый метод `auto_create_menus_if_needed()` для автоматического создания
- Новый метод `sort_menus_by_template()` для сортировки по шаблону
- Новый метод `sort_single_menu_by_template($menu_id)` для обработки одного меню
- Новый метод `get_language_name($lang_slug)` для получения имени языка
- AJAX endpoint `as_pcm_sort_menu` для обработки запросов сортировки
- Добавлены переводы для новых сообщений

### Использование
1. Откройте настройки плагина (Оформление → AS Product Categories Menu)
2. Нажмите **"Run synchronization"** — при первом запуске автоматически создаст меню для всех языков
3. Нажмите **"Sort menu by template"** — упорядочит категории и удалит элементы вне списка
4. Проверьте результат в Оформление → Меню

---

## Version 1.2.1 (предыдущая)
- Базовая синхронизация категорий с меню
- Поддержка Polylang
- Кастомный walker для рендеринга
- Замена виджета WooCommerce
