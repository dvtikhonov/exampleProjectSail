package ru.sail.messenger.link;

import static org.junit.jupiter.api.Assertions.assertEquals;

import java.net.URI;
import org.junit.jupiter.api.Test;
import ru.sail.messenger.port.ChosenMessenger;

class MessengerChoiceDestinationsTest {

    private final MessengerChoiceDestinations destinations =
            new MessengerChoiceDestinations(new MessengerBotLinks());

    @Test
    void itSendsYandexEdaToTheRestaurantAndKeepsBotAddresses() {
        URI eda = destinations.location(ChosenMessenger.YANDEX_EDA);

        assertEquals("https", eda.getScheme());
        assertEquals("eda.yandex.ru", eda.getHost());
        assertEquals("/restaurant/obedov_db29t", eda.getPath());
        assertEquals(
                "https://t.me/obedov_bot",
                destinations.location(ChosenMessenger.TELEGRAM).toString()
        );
        assertEquals(
                "https://max.ru/id421816864057_bot?start=register",
                destinations.location(ChosenMessenger.MAX).toString()
        );
    }
}
