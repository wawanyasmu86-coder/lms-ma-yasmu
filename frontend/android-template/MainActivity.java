package id.al.musaadah.akidah;

import android.os.Bundle;
import com.getcapacitor.BridgeActivity;

public class MainActivity extends BridgeActivity {
    @Override
    public void onCreate(Bundle savedInstanceState) {
        registerPlugin(LocalSchoolPlugin.class);
        super.onCreate(savedInstanceState);
    }
}
