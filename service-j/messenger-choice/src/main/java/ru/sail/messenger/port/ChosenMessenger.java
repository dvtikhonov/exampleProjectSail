package ru.sail.messenger.port;

import java.util.Optional;

/**
 * Какой переход выбрали на странице.
 * {@code path} стоит в {@code /messenger/go/{path}}, {@code code} уходит в лог.
 * Адрес бота и ресторана здесь не хранится.
 */
public enum ChosenMessenger {

    TELEGRAM("telegram", "telegram"),
    MAX("max", "max"),
    YANDEX_EDA("eda", "eda.yandex.ru");

    private final String path;
    private final String code;

    ChosenMessenger(String path, String code) {
        this.path = path;
        this.code = code;
    }

    /**
     * Сегмент {@code /messenger/go/{path}}.
     */
    public String path() {
        return path;
    }

    /**
     * Значение поля {@code messenger} в теле записи клика.
     */
    public String code() {
        return code;
    }

    /**
     * @param path {@code telegram}, {@code max} или {@code eda}; ник бота, хост и URL не подходят
     */
    public static Optional<ChosenMessenger> fromCode(String path) {
        if (path == null || path.isEmpty()) {
            return Optional.empty();
        }
        for (ChosenMessenger messenger : values()) {
            if (messenger.path.equals(path)) {
                return Optional.of(messenger);
            }
        }
        return Optional.empty();
    }
}
