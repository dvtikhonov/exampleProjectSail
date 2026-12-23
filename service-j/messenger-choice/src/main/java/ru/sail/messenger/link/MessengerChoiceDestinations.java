package ru.sail.messenger.link;

import java.net.URI;
import java.util.Objects;
import ru.sail.messenger.port.ChosenMessenger;

/**
 * Публичные адреса перехода со страницы выбора.
 * Ботов отдаёт {@link MessengerBotLinks}, ресторан Яндекс Еды хранится здесь.
 * Лог клика этот класс не вызывает и код выбора в URL не превращает обратно.
 */
public final class MessengerChoiceDestinations {

    private static final URI YANDEX_EDA = URI.create("https://eda.yandex.ru/restaurant/obedov_db29t");

    private final MessengerBotLinks botLinks;

    public MessengerChoiceDestinations(MessengerBotLinks botLinks) {
        this.botLinks = Objects.requireNonNull(botLinks, "botLinks");
    }

    /**
     * Адрес для редиректа. Аргумент — уже разобранный выбор, не строка из запроса.
     */
    public URI location(ChosenMessenger messenger) {
        Objects.requireNonNull(messenger, "messenger");
        return switch (messenger) {
            case TELEGRAM, MAX -> botLinks.location(messenger);
            case YANDEX_EDA -> YANDEX_EDA;
        };
    }
}
